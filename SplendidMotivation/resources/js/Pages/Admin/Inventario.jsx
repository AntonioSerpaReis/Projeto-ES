import {
    CategoryFormModal,
    DeleteCategoryModal,
    DeleteEquipmentModal,
    EquipmentFormModal,
} from '@/Components/Equipamentos/InventoryModals';
import Button from '@/Components/ui/forms/Button';
import { EditIcon, SearchIcon, TrashIcon } from '@/Components/ui/Icons';
import PageHeader from '@/Components/ui/layout/PageHeader';
import StatCard from '@/Components/ui/data/StatCard';
import StatusBadge from '@/Components/ui/data/StatusBadge';
import AdminLayout from '@/Layouts/AdminLayout';
import { euro } from '@/lib/money';
import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';

/**
 * Admin · Inventário (ecrã 19, Figma 46:1301) com os popups de equipamento e categoria.
 * Dados reais (props do InventarioController); criar/editar/eliminar vai pela API /api/v1.
 */
const PER_PAGE = 10;
const statuses = {
    available: { label: 'Disponível', variant: 'outline' },
    rented: { label: 'Alugado', variant: 'solid' },
    maintenance: { label: 'Em manutenção', variant: 'outline' },
    inactive: { label: 'Inativo', variant: 'outline' },
};
const selectClasses =
    'rounded border border-border bg-bg py-2.5 pl-4 pr-9 text-sm+ font-medium text-text focus:border-text focus:ring-0';

function openNewFromQuery() {
    return typeof window !== 'undefined' && new URLSearchParams(window.location.search).has('novo');
}

export default function Inventario({ stats, categories, equipment }) {
    const [search, setSearch] = useState('');
    const [category, setCategory] = useState('');
    const [status, setStatus] = useState('');
    const [sort, setSort] = useState('name');
    const [page, setPage] = useState(1);
    const [notice, setNotice] = useState(null);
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
            .filter((e) => !term || `${e.name} ${e.reference ?? ''}`.toLowerCase().includes(term))
            .filter((e) => !category || String(e.category_id) === category)
            .filter((e) => !status || e.status === status)
            .sort(sorters[sort]);
    }, [equipment, search, category, status, sort]);

    const equipmentCount = categories.reduce((s, c) => s + c.count, 0);
    const pages = Math.max(1, Math.ceil(rows.length / PER_PAGE));
    const current = Math.min(page, pages);
    const visibleRows = rows.slice((current - 1) * PER_PAGE, current * PER_PAGE);
    const firstShown = rows.length === 0 ? 0 : (current - 1) * PER_PAGE + 1;
    const lastShown = rows.length === 0 ? 0 : firstShown + visibleRows.length - 1;
    const filterChange = (setter) => (event) => {
        setter(event.target.value);
        setPage(1);
    };

    return (
        <AdminLayout active="inventario">
            <Head title="Inventário" />

            <PageHeader
                title="Inventário de equipamentos"
                subtitle="Adiciona, atualiza e remove equipamentos do catálogo."
                actions={
                    <>
                        <Button variant="outline" onClick={() => setCategoryModal({ item: null, key: Date.now() })}>
                            + Criar categoria
                        </Button>
                        <Button onClick={() => setEquipmentModal({ item: null, key: Date.now() })}>+ Adicionar equipamento</Button>
                    </>
                }
            />

            {notice && (
                <div role="status" className="mb-6 flex items-start justify-between gap-4 rounded border border-border bg-surface-2 px-4 py-3 text-sm+ text-text">
                    <p>{notice}</p>
                    <button type="button" onClick={() => setNotice(null)} aria-label="Fechar aviso" className="text-text-muted hover:text-text">
                        ✕
                    </button>
                </div>
            )}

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
                                <span className="text-xs+ text-text-muted">
                                    {c.count === 1 ? '1 equipamento' : `${c.count} equipamentos`}
                                    {c.is_visible ? '' : ' · oculta'}
                                </span>
                            </div>
                            <div className="flex gap-1.5">
                                <button
                                    type="button"
                                    onClick={() => setCategoryModal({ item: c, key: Date.now() })}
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
                        onChange={filterChange(setSearch)}
                        placeholder="Pesquisar por nome ou referência"
                        className="w-full border-0 bg-transparent px-0 py-3 text-sm+ text-text placeholder:text-text-muted focus:ring-0"
                    />
                </label>
                <div className="flex flex-wrap gap-3">
                    <select aria-label="Categoria" value={category} onChange={filterChange(setCategory)} className={selectClasses}>
                        <option value="">Categoria</option>
                        {categories.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.name}
                            </option>
                        ))}
                    </select>
                    <select aria-label="Estado" value={status} onChange={filterChange(setStatus)} className={selectClasses}>
                        <option value="">Estado</option>
                        {Object.entries(statuses).map(([key, s]) => (
                            <option key={key} value={key}>
                                {s.label}
                            </option>
                        ))}
                    </select>
                    <select aria-label="Ordenar" value={sort} onChange={filterChange(setSort)} className={selectClasses}>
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
                        {visibleRows.map((e) => (
                            <tr key={e.id} className="border-b border-border last:border-b-0">
                                <td className="px-6 py-4">
                                    <div className="flex items-center gap-4">
                                        {e.image_url ? (
                                            <img src={e.image_url} alt="" className="size-10 shrink-0 rounded object-cover" />
                                        ) : (
                                            <span aria-hidden="true" className="size-10 shrink-0 rounded bg-gradient-to-r from-[#333] to-[#0a0a0a]" />
                                        )}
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
                                        <button type="button" onClick={() => setEquipmentModal({ item: e, key: Date.now() })} className="font-medium text-text hover:underline">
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
                    A mostrar {firstShown}–{lastShown} de {rows.length} equipamentos
                </p>
                <div className="flex gap-3">
                    <Button variant="outline" disabled={current <= 1} onClick={() => setPage(current - 1)}>
                        Anterior
                    </Button>
                    <Button variant="outline" disabled={current >= pages} onClick={() => setPage(current + 1)}>
                        Seguinte
                    </Button>
                </div>
            </div>

            <EquipmentFormModal
                key={`eq-${equipmentModal?.key ?? 'fechado'}`}
                show={equipmentModal !== null}
                equipment={equipmentModal?.item ?? null}
                categories={categories}
                onClose={() => setEquipmentModal(null)}
                onSaved={setNotice}
            />
            <DeleteEquipmentModal
                key={`del-eq-${deleteEquipment?.id ?? 'fechado'}`}
                equipment={deleteEquipment}
                onClose={() => setDeleteEquipment(null)}
                onSaved={setNotice}
            />
            <CategoryFormModal
                key={`cat-${categoryModal?.key ?? 'fechado'}`}
                show={categoryModal !== null}
                category={categoryModal?.item ?? null}
                onClose={() => setCategoryModal(null)}
                onSaved={setNotice}
            />
            <DeleteCategoryModal
                key={`del-cat-${deleteCategory?.id ?? 'fechado'}`}
                category={deleteCategory}
                categories={categories}
                equipment={equipment}
                onClose={() => setDeleteCategory(null)}
                onSaved={setNotice}
            />
        </AdminLayout>
    );
}
