import {
    CategoryFormModal,
    DeleteCategoryModal,
    DeleteEquipmentModal,
    EquipmentFormModal,
} from '@/Components/Equipamentos/InventoryModals';
import Button from '@/Components/ui/Button';
import { EditIcon, SearchIcon, TrashIcon } from '@/Components/ui/Icons';
import PageHeader from '@/Components/ui/PageHeader';
import StatCard from '@/Components/ui/StatCard';
import StatusBadge from '@/Components/ui/StatusBadge';
import AdminLayout from '@/Layouts/AdminLayout';
import { euro } from '@/lib/money';
import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';

/**
 * Admin · Inventário (ecrã 19, Figma 46:1301) com os popups de equipamento e categoria.
 * Dados de exemplo até à API de equipamentos (Fase 2).
 */
const statuses = {
    available: { label: 'Disponível', variant: 'outline' },
    rented: { label: 'Alugado', variant: 'solid' },
    maintenance: { label: 'Em manutenção', variant: 'outline' },
};
const selectClasses =
    'rounded border border-border bg-bg py-2.5 pl-4 pr-9 text-sm+ font-medium text-text focus:border-text focus:ring-0';

function openNewFromQuery() {
    return typeof window !== 'undefined' && new URLSearchParams(window.location.search).has('novo');
}

export default function Inventario({ stats, categories, equipment, total }) {
    const [search, setSearch] = useState('');
    const [category, setCategory] = useState('');
    const [status, setStatus] = useState('');
    const [sort, setSort] = useState('name');
    const [equipmentModal, setEquipmentModal] = useState(() => (openNewFromQuery() ? { item: null } : null));
    const [deleteEquipment, setDeleteEquipment] = useState(null);
    const [categoryModal, setCategoryModal] = useState(null);
    const [deleteCategory, setDeleteCategory] = useState(null);

    const rows = useMemo(() => {
        const term = search.trim().toLowerCase();
        const sorters = {
            name: (a, b) => a.name.localeCompare(b.name, 'pt'),
            price: (a, b) => b.daily_rate - a.daily_rate,
            stock: (a, b) => a.stock_available - b.stock_available,
        };

        return equipment
            .filter((e) => !term || `${e.name} ${e.reference}`.toLowerCase().includes(term))
            .filter((e) => !category || String(e.category_id) === category)
            .filter((e) => !status || e.status === status)
            .sort(sorters[sort]);
    }, [equipment, search, category, status, sort]);

    const equipmentCount = categories.reduce((s, c) => s + c.count, 0);

    return (
        <AdminLayout active="inventario">
            <Head title="Inventário" />

            <PageHeader
                title="Inventário de equipamentos"
                subtitle="Adiciona, atualiza e remove equipamentos do catálogo."
                actions={
                    <>
                        <Button variant="outline" onClick={() => setCategoryModal({ item: null })}>
                            + Criar categoria
                        </Button>
                        <Button onClick={() => setEquipmentModal({ item: null })}>+ Adicionar equipamento</Button>
                    </>
                }
            />

            <div className="mb-8 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                {stats.map((s) => (
                    <StatCard key={s.label} {...s} />
                ))}
            </div>

            <section aria-labelledby="categorias-titulo" className="mb-8 flex flex-col gap-4">
                <div className="flex items-center justify-between">
                    <h2 id="categorias-titulo" className="text-[20px] font-semibold text-text">
                        Categorias
                    </h2>
                    <span className="text-sm text-text-muted">
                        {categories.length} categorias · {equipmentCount} equipamentos
                    </span>
                </div>
                <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6">
                    {categories.map((c) => (
                        <li key={c.id} className="flex items-center justify-between gap-2 rounded-card border border-border bg-surface px-4 py-3">
                            <div className="flex min-w-0 flex-col">
                                <span className="truncate text-[15px] font-semibold text-text">{c.name}</span>
                                <span className="text-xs+ text-text-muted">{c.count} equipamentos</span>
                            </div>
                            <div className="flex gap-1.5">
                                <button
                                    type="button"
                                    onClick={() => setCategoryModal({ item: c })}
                                    aria-label={`Editar categoria ${c.name}`}
                                    className="flex size-8 items-center justify-center rounded border border-border text-text hover:bg-surface-2"
                                >
                                    <EditIcon className="size-3.5" />
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setDeleteCategory(c)}
                                    aria-label={`Eliminar categoria ${c.name}`}
                                    className="flex size-8 items-center justify-center rounded border border-border text-text hover:bg-surface-2"
                                >
                                    <TrashIcon className="size-3.5" />
                                </button>
                            </div>
                        </li>
                    ))}
                </ul>
            </section>

            <div className="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <label className="flex items-center gap-2.5 rounded border border-border bg-surface-2 px-4 lg:w-[360px]">
                    <SearchIcon className="size-3.5 text-text-muted" />
                    <span className="sr-only">Pesquisar equipamento</span>
                    <input
                        type="search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Pesquisar por nome ou referência"
                        className="w-full border-0 bg-transparent px-0 py-3 text-sm+ text-text placeholder:text-text-muted focus:ring-0"
                    />
                </label>
                <div className="flex flex-wrap gap-3">
                    <select aria-label="Categoria" value={category} onChange={(e) => setCategory(e.target.value)} className={selectClasses}>
                        <option value="">Categoria</option>
                        {categories.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.name}
                            </option>
                        ))}
                    </select>
                    <select aria-label="Estado" value={status} onChange={(e) => setStatus(e.target.value)} className={selectClasses}>
                        <option value="">Estado</option>
                        {Object.entries(statuses).map(([key, s]) => (
                            <option key={key} value={key}>
                                {s.label}
                            </option>
                        ))}
                    </select>
                    <select aria-label="Ordenar" value={sort} onChange={(e) => setSort(e.target.value)} className={selectClasses}>
                        <option value="name">Ordenar: nome</option>
                        <option value="price">Ordenar: preço</option>
                        <option value="stock">Ordenar: stock</option>
                    </select>
                </div>
            </div>

            <div className="overflow-x-auto rounded-frame border border-border bg-surface">
                <table className="w-full min-w-[860px] text-sm+">
                    <thead>
                        <tr className="border-b border-border bg-surface-2 text-left text-xs font-semibold tracking-label text-text-muted">
                            <th scope="col" className="px-6 py-3.5">EQUIPAMENTO</th>
                            <th scope="col" className="px-4 py-3.5">CATEGORIA</th>
                            <th scope="col" className="px-4 py-3.5 text-right">PREÇO/DIA</th>
                            <th scope="col" className="px-4 py-3.5 text-right">STOCK</th>
                            <th scope="col" className="px-4 py-3.5">ESTADO</th>
                            <th scope="col" className="px-6 py-3.5">AÇÕES</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.length === 0 && (
                            <tr>
                                <td colSpan={6} className="px-6 py-10 text-center text-text-muted">
                                    Nenhum equipamento encontrado.
                                </td>
                            </tr>
                        )}
                        {rows.map((e) => (
                            <tr key={e.id} className="border-b border-border last:border-b-0">
                                <td className="px-6 py-4">
                                    <div className="flex items-center gap-4">
                                        <span aria-hidden="true" className="size-10 shrink-0 rounded bg-gradient-to-r from-[#333] to-[#0a0a0a]" />
                                        <span className="flex flex-col">
                                            <span className="font-semibold text-text">{e.name}</span>
                                            <span className="text-xs+ text-text-muted">{e.reference}</span>
                                        </span>
                                    </div>
                                </td>
                                <td className="px-4 py-4 text-text-muted">{e.category}</td>
                                <td className="px-4 py-4 text-right text-text-muted">{euro(e.daily_rate)}</td>
                                <td className="px-4 py-4 text-right text-text-muted">
                                    {e.stock_available} / {e.stock_total}
                                </td>
                                <td className="px-4 py-4">
                                    <StatusBadge label={statuses[e.status].label} variant={statuses[e.status].variant} />
                                </td>
                                <td className="px-6 py-4">
                                    <div className="flex gap-4">
                                        <button type="button" onClick={() => setEquipmentModal({ item: e })} className="font-medium text-text hover:underline">
                                            Editar
                                        </button>
                                        <button type="button" onClick={() => setDeleteEquipment(e)} className="text-text-muted hover:text-text">
                                            Eliminar
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <div className="mt-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <p className="text-sm text-text-muted">
                    A mostrar 1–{rows.length} de {total} equipamentos
                </p>
                <div className="flex gap-3">
                    <Button variant="outline" disabled>
                        Anterior
                    </Button>
                    <Button variant="outline" disabled title="Paginação com a API de equipamentos">
                        Seguinte
                    </Button>
                </div>
            </div>

            <EquipmentFormModal
                key={`eq-${equipmentModal?.item?.id ?? 'novo'}`}
                show={equipmentModal !== null}
                equipment={equipmentModal?.item ?? null}
                categories={categories}
                onClose={() => setEquipmentModal(null)}
            />
            <DeleteEquipmentModal equipment={deleteEquipment} onClose={() => setDeleteEquipment(null)} />
            <CategoryFormModal
                key={`cat-${categoryModal?.item?.id ?? 'nova'}`}
                show={categoryModal !== null}
                category={categoryModal?.item ?? null}
                onClose={() => setCategoryModal(null)}
            />
            <DeleteCategoryModal category={deleteCategory} categories={categories} onClose={() => setDeleteCategory(null)} />
        </AdminLayout>
    );
}
