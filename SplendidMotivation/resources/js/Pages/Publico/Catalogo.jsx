import Button from '@/Components/ui/forms/Button';
import EquipmentCard from '@/Components/ui/data/EquipmentCard';
import Pagination from '@/Components/ui/data/Pagination';
import PublicLayout from '@/Layouts/PublicLayout';
import api from '@/lib/api';
import { isAvailable, summary } from '@/lib/equipamentos/equipment';
import { euro } from '@/lib/money';
import { Head } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

/**
 * Catálogo (ecrã 4, Figma 4:212).
 * A primeira página vem nas props; pesquisa, filtros, ordenação e páginas vão por GET /api/v1/catalogo.
 */
export const PER_PAGE = 9;
const MAX_PRICE = 500;
// Os filtros aplicam-se sozinhos; o atraso junta as mudanças rápidas (escrever, arrastar o preço).
const FILTER_DELAY_MS = 300;

const sorts = {
    most_popular: 'Mais populares',
    price_asc: 'Preço: mais baixo',
    price_desc: 'Preço: mais alto',
    newest: 'Mais recentes',
};

const sectionLabel = 'text-xs+ font-semibold tracking-[1.2px] text-text-muted';
const fieldClasses =
    'w-full rounded border border-border bg-surface-2 px-3.5 py-3 text-sm+ text-text focus:border-text focus:ring-0 [color-scheme:dark]';

const emptyFilters = () => ({ categories: [], maxPrice: MAX_PRICE, start: '', end: '', onlyAvailable: false });

/** Parâmetros de GET /catalogo (equipamentosopenapi_1.yaml) a partir do estado da página. */
export function catalogParams({ applied, search, sort, page }) {
    const params = { page, per_page: PER_PAGE, sort_by: sort };
    if (search.trim()) params.search = search.trim();
    if (applied.categories.length > 0) params.category = applied.categories;
    if (applied.maxPrice < MAX_PRICE) params.max_price = applied.maxPrice;
    if (applied.start && applied.end) {
        params.start_date = applied.start;
        params.end_date = applied.end;
        if (applied.onlyAvailable) params.available_only = true;
    }

    return params;
}

export default function Catalogo({ categories = [], catalog, initialCategories = [] }) {
    const [search, setSearch] = useState('');
    const [sort, setSort] = useState('most_popular');
    const [page, setPage] = useState(catalog?.current_page ?? 1);
    const [filters, setFilters] = useState(() => ({ ...emptyFilters(), categories: initialCategories }));
    const [refresh, setRefresh] = useState(0); // "Aplicar filtros": pede já, sem esperar o atraso
    const [result, setResult] = useState(catalog ?? { total_found: 0, current_page: 1, last_page: 1, items: [] });
    const [error, setError] = useState(false);
    const firstRender = useRef(true);
    const immediate = useRef(false);

    useEffect(() => {
        // A primeira página já veio do servidor com estes filtros.
        if (firstRender.current) {
            firstRender.current = false;

            return undefined;
        }

        const controller = new AbortController();
        const timer = setTimeout(() => {
            api.get('/catalogo', { params: catalogParams({ applied: filters, search, sort, page }), signal: controller.signal })
                .then(({ data }) => {
                    setResult(data);
                    setError(false);
                })
                .catch((e) => {
                    if (e?.code !== 'ERR_CANCELED') setError(true);
                });
        }, immediate.current ? 0 : FILTER_DELAY_MS);
        immediate.current = false;

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [filters, search, sort, page, refresh]);

    const visible = result.items;
    const pages = Math.max(1, result.last_page);
    const current = Math.min(page, pages);

    /** Muda os filtros e volta à página 1 (o pedido à API sai pelo useEffect). */
    const updateFilters = (change) => {
        setFilters(change);
        setPage(1);
    };

    const toggleCategory = (slug) =>
        updateFilters((d) => ({
            ...d,
            categories: d.categories.includes(slug) ? d.categories.filter((c) => c !== slug) : [...d.categories, slug],
        }));

    const apply = (event) => {
        event.preventDefault();
        immediate.current = true;
        setRefresh((n) => n + 1);
    };

    const clear = () => updateFilters(emptyFilters());

    return (
        <PublicLayout>
            <Head title="Catálogo" />

            <div className="mx-auto w-full max-w-site px-5 md:px-10 xl:px-20">
                <header className="flex flex-col gap-6 py-10 lg:flex-row lg:items-end lg:justify-between lg:py-14">
                    <div className="flex flex-col gap-2.5">
                        <h1 className="text-[34px] font-bold tracking-[-0.44px] text-text md:text-[44px]">
                            Catálogo de equipamentos
                        </h1>
                        <p className="text-md+ text-text-muted">Pesquisa, filtra e reserva equipamento para o teu evento.</p>
                    </div>
                    <label className="flex w-full items-center gap-2.5 rounded-[10px] border border-border bg-surface-2 px-[18px] py-[14px] lg:w-[420px]">
                        <span aria-hidden="true" className="text-lg text-text-muted">
                            ⌕
                        </span>
                        <span className="sr-only">Pesquisar equipamento</span>
                        <input
                            type="search"
                            value={search}
                            onChange={(e) => {
                                setSearch(e.target.value);
                                setPage(1);
                            }}
                            placeholder="Pesquisar equipamento…"
                            className="w-full border-0 bg-transparent p-0 text-base text-text placeholder:text-text-muted focus:ring-0"
                        />
                    </label>
                </header>

                <div className="flex flex-col gap-10 pb-24 lg:flex-row lg:items-start">
                    {/* Filtros */}
                    <form
                        onSubmit={apply}
                        aria-label="Filtros"
                        className="flex w-full flex-col gap-7 rounded-frame border border-border bg-surface p-6 lg:w-[280px] lg:shrink-0"
                    >
                        <div className="flex items-center justify-between">
                            <h2 className="text-lg font-semibold text-text">Filtros</h2>
                            <button type="button" onClick={clear} className="text-sm text-text-muted hover:text-text">
                                Limpar
                            </button>
                        </div>
                        <div className="h-px bg-border" />

                        <fieldset className="flex flex-col gap-3.5">
                            <legend className={`${sectionLabel} mb-3.5`}>CATEGORIA</legend>
                            {categories.map((category) => {
                                const checked = filters.categories.includes(category.slug);

                                return (
                                    <label key={category.slug} className="flex cursor-pointer items-center gap-2.5">
                                        <input
                                            type="checkbox"
                                            checked={checked}
                                            onChange={() => toggleCategory(category.slug)}
                                            className="size-[18px] rounded-[4px] border-border bg-surface-2 text-primary focus:ring-text focus:ring-offset-bg"
                                        />
                                        <span className={`text-sm+ ${checked ? 'text-text' : 'text-text-muted'}`}>
                                            {category.name}
                                        </span>
                                    </label>
                                );
                            })}
                        </fieldset>
                        <div className="h-px bg-border" />

                        <div className="flex flex-col gap-3.5">
                            <label htmlFor="preco-maximo" className={sectionLabel}>
                                PREÇO MÁXIMO / DIA
                            </label>
                            <input
                                id="preco-maximo"
                                type="range"
                                min={0}
                                max={MAX_PRICE}
                                step={10}
                                value={filters.maxPrice}
                                onChange={(e) => updateFilters((d) => ({ ...d, maxPrice: Number(e.target.value) }))}
                                className="h-5 w-full cursor-pointer accent-primary"
                            />
                            <div className="flex items-center justify-between text-sm">
                                <span className="text-text-muted">€0</span>
                                <span className="font-semibold text-text">{euro(filters.maxPrice)}</span>
                                <span className="text-text-muted">{euro(MAX_PRICE)}</span>
                            </div>
                        </div>
                        <div className="h-px bg-border" />

                        <div className="flex flex-col gap-3.5">
                            <p className={sectionLabel}>PERÍODO DE ALUGUER</p>
                            <label className="flex flex-col gap-2">
                                <span className="text-sm font-medium text-text-muted">Data de início</span>
                                <input
                                    type="date"
                                    value={filters.start}
                                    onChange={(e) => updateFilters((d) => ({ ...d, start: e.target.value }))}
                                    className={fieldClasses}
                                />
                            </label>
                            <label className="flex flex-col gap-2">
                                <span className="text-sm font-medium text-text-muted">Data de fim</span>
                                <input
                                    type="date"
                                    min={filters.start || undefined}
                                    value={filters.end}
                                    onChange={(e) => updateFilters((d) => ({ ...d, end: e.target.value }))}
                                    className={fieldClasses}
                                />
                            </label>
                            <label className="flex cursor-pointer items-center gap-2.5">
                                <input
                                    type="checkbox"
                                    checked={filters.onlyAvailable}
                                    onChange={(e) => updateFilters((d) => ({ ...d, onlyAvailable: e.target.checked }))}
                                    className="size-[18px] rounded-[4px] border-border bg-surface-2 text-primary focus:ring-text focus:ring-offset-bg"
                                />
                                <span className={`text-sm+ ${filters.onlyAvailable ? 'text-text' : 'text-text-muted'}`}>
                                    Mostrar só disponíveis
                                </span>
                            </label>
                        </div>

                        <Button type="submit" className="w-full">
                            Aplicar filtros
                        </Button>
                    </form>

                    {/* Resultados */}
                    <section aria-label="Resultados" className="flex min-w-0 flex-1 flex-col gap-6">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <p className="text-base text-text-muted" aria-live="polite">
                                {result.total_found === 1
                                    ? '1 equipamento encontrado'
                                    : `${result.total_found} equipamentos encontrados`}
                            </p>
                            <label className="flex items-center gap-2 rounded border border-border px-3.5 py-1 text-sm">
                                <span className="text-text-muted">Ordenar por:</span>
                                <select
                                    value={sort}
                                    onChange={(e) => {
                                        immediate.current = true;
                                        setSort(e.target.value);
                                        setPage(1);
                                    }}
                                    className="border-0 bg-transparent py-1.5 pl-0 pr-7 text-sm font-medium text-text focus:ring-0"
                                >
                                    {Object.entries(sorts).map(([key, label]) => (
                                        <option key={key} value={key} className="bg-surface">
                                            {label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        </div>

                        {error && (
                            <p role="alert" className="rounded-card border border-border bg-surface px-5 py-4 text-sm+ text-text-muted">
                                Não foi possível atualizar o catálogo. Tenta novamente dentro de momentos.
                            </p>
                        )}

                        {visible.length === 0 ? (
                            <div className="flex flex-col items-center gap-4 rounded-frame border border-border bg-surface px-6 py-16 text-center">
                                <p className="text-lg font-semibold text-text">Nenhum equipamento encontrado</p>
                                <p className="text-sm+ text-text-muted">Experimenta alterar a pesquisa ou limpar os filtros.</p>
                                <Button variant="outline" onClick={clear}>
                                    Limpar filtros
                                </Button>
                            </div>
                        ) : (
                            <div className="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
                                {visible.map((item) => (
                                    <EquipmentCard
                                        key={item.id}
                                        href={route('catalogo.show', item.slug)}
                                        category={item.category?.name}
                                        name={item.name}
                                        summary={summary(item)}
                                        dailyRate={item.daily_rate}
                                        imageUrl={item.image_url}
                                        available={isAvailable(item)}
                                    />
                                ))}
                            </div>
                        )}

                        <Pagination
                            page={current}
                            pages={pages}
                            onChange={(p) => {
                                immediate.current = true;
                                setPage(p);
                            }}
                        />
                    </section>
                </div>
            </div>
        </PublicLayout>
    );
}
