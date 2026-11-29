import Avatar, { roleLabels } from '@/Components/ui/Avatar';
import Button from '@/Components/ui/Button';
import { CloseIcon, SearchIcon } from '@/Components/ui/Icons';
import Modal from '@/Components/ui/Modal';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import StatusBadge from '@/Components/ui/StatusBadge';
import AdminLayout from '@/Layouts/AdminLayout';
import api, { errorMessage } from '@/lib/api';
import { paddedDate } from '@/lib/dates';
import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

/**
 * Admin · Gestão de utilizadores (ecrã 24, Figma 47:1859). Dados reais (UserAdminService).
 * Editar (papel, nome, telemóvel) e remover/reativar vão pela API /api/v1/utilizadores; o papel
 * também muda no Auth0 (Management API). Sem papel no Auth0 = cliente.
 */
const roleShort = { user: 'Cliente', staff: 'Staff', admin: 'Admin' };
const roleVariant = { user: 'muted', staff: 'outline', admin: 'solid' };
const fieldClasses =
    'w-full rounded border border-border bg-surface-2 px-4 py-3 text-[15px] text-text placeholder:text-text-muted focus:border-text focus:ring-0';

function query(filters, extra = {}) {
    const q = { ...filters, ...extra };
    Object.keys(q).forEach((k) => (q[k] === null || q[k] === '' || q[k] === undefined) && delete q[k]);

    return q;
}

function EditUserModal({ user, isSelf, onClose, onSaved }) {
    const [form, setForm] = useState(() => ({ name: user?.name ?? '', phone: user?.phone ?? '', role: user?.role ?? 'user' }));
    const [error, setError] = useState(null);
    const [saving, setSaving] = useState(false);

    const submit = async (e) => {
        e.preventDefault();
        setSaving(true);
        setError(null);
        try {
            const payload = { name: form.name, phone: form.phone || null };
            if (!isSelf) payload.role = form.role;
            await api.put(`/utilizadores/${user.id}`, payload);
            onSaved('Utilizador atualizado com sucesso.');
        } catch (err) {
            setError(errorMessage(err));
        } finally {
            setSaving(false);
        }
    };

    return (
        <Modal show={user !== null} onClose={onClose} maxWidth="lg">
            {user && (
                <form onSubmit={submit} className="flex flex-col gap-5 p-6 sm:p-8">
                    <div className="flex items-start justify-between gap-4">
                        <div className="flex flex-col gap-1">
                            <h2 className="text-[22px] font-bold text-text">Editar utilizador</h2>
                            <p className="text-sm text-text-muted">{user.email}</p>
                        </div>
                        <button type="button" onClick={onClose} aria-label="Fechar" className="text-text-muted hover:text-text">
                            <CloseIcon className="size-5" />
                        </button>
                    </div>
                    <label className="flex flex-col gap-2">
                        <span className="text-sm font-medium text-text-muted">Nome</span>
                        <input required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className={fieldClasses} />
                    </label>
                    <label className="flex flex-col gap-2">
                        <span className="text-sm font-medium text-text-muted">Telemóvel</span>
                        <input
                            type="tel"
                            value={form.phone}
                            onChange={(e) => setForm({ ...form, phone: e.target.value })}
                            placeholder="+351 912 345 678"
                            className={fieldClasses}
                        />
                    </label>
                    <label className="flex flex-col gap-2">
                        <span className="text-sm font-medium text-text-muted">Perfil</span>
                        <select
                            value={form.role}
                            disabled={isSelf}
                            onChange={(e) => setForm({ ...form, role: e.target.value })}
                            className={`${fieldClasses} disabled:opacity-60`}
                            aria-describedby="perfil-ajuda"
                        >
                            <option value="user">Cliente</option>
                            <option value="staff">Staff</option>
                            <option value="admin">Admin</option>
                        </select>
                        <span id="perfil-ajuda" className="text-xs+ text-text-muted">
                            {isSelf
                                ? 'Não podes alterar o teu próprio papel.'
                                : 'O papel define o que a pessoa pode abrir: cliente, operações (Staff) ou gestão (Admin).'}
                        </span>
                    </label>
                    {error && (
                        <p role="alert" className="text-sm text-red-400">
                            {error}
                        </p>
                    )}
                    <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <Button variant="outline" onClick={onClose}>
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={saving}>
                            {saving ? 'A guardar…' : 'Guardar alterações'}
                        </Button>
                    </div>
                </form>
            )}
        </Modal>
    );
}

function RemoveUserModal({ user, onClose, onDone }) {
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);

    const confirm = async () => {
        setBusy(true);
        setError(null);
        try {
            await api.delete(`/utilizadores/${user.id}`);
            onDone('Utilizador desativado com sucesso.');
        } catch (err) {
            setError(errorMessage(err));
        } finally {
            setBusy(false);
        }
    };

    return (
        <Modal show={user !== null} onClose={onClose} maxWidth="lg">
            {user && (
                <div className="flex flex-col gap-5 p-6 sm:p-8">
                    <div className="flex flex-col gap-2">
                        <h2 className="text-[22px] font-bold text-text">Remover {user.name}?</h2>
                        <p className="text-sm leading-5 text-text-muted">
                            A conta fica desativada e deixa de conseguir entrar. O histórico de reservas mantém-se e a conta pode ser
                            reativada mais tarde.
                        </p>
                    </div>
                    {error && (
                        <p role="alert" className="text-sm text-red-400">
                            {error}
                        </p>
                    )}
                    <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <Button variant="outline" onClick={onClose}>
                            Cancelar
                        </Button>
                        <Button onClick={confirm} disabled={busy}>
                            {busy ? 'A remover…' : 'Remover utilizador'}
                        </Button>
                    </div>
                </div>
            )}
        </Modal>
    );
}

export default function Utilizadores({ users, counts, filters }) {
    const { auth } = usePage().props;
    const [search, setSearch] = useState(filters.search ?? '');
    const [selectedId, setSelectedId] = useState(users.items[0]?.id ?? null);
    const [editing, setEditing] = useState(null);
    const [removing, setRemoving] = useState(null);
    const [message, setMessage] = useState(null);
    const first = useRef(true);

    const selected = users.items.find((u) => u.id === selectedId) ?? null;

    const visit = (extra) =>
        router.get(route('admin.utilizadores'), query(filters, extra), { preserveState: true, preserveScroll: true, replace: true });

    // Pesquisa no servidor com um pequeno atraso enquanto se escreve.
    useEffect(() => {
        if (first.current) {
            first.current = false;
            return undefined;
        }
        const t = setTimeout(() => visit({ search, page: null }), 350);

        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const reload = (text) => {
        setEditing(null);
        setRemoving(null);
        setMessage(text);
        router.reload({ only: ['users', 'counts'] });
    };

    const restore = async (user) => {
        try {
            await api.put(`/utilizadores/${user.id}`, { restore: true });
            reload('Utilizador reativado com sucesso.');
        } catch (err) {
            setMessage(errorMessage(err));
        }
    };

    const tabs = [
        { role: null, label: `Todos · ${counts.all}` },
        { role: 'user', label: `Clientes · ${counts.user}` },
        { role: 'staff', label: `Staff · ${counts.staff}` },
        { role: 'admin', label: `Admins · ${counts.admin}` },
    ];

    return (
        <AdminLayout active="utilizadores">
            <Head title="Gestão de utilizadores" />

            <PageHeader title="Gestão de utilizadores" subtitle="Consulta, edita e remove contas da plataforma." />

            {message && (
                <p role="status" className="mb-5 rounded-card border border-border bg-surface px-5 py-3 text-sm text-text">
                    {message}
                </p>
            )}

            <div className="mb-6 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <label className="flex items-center gap-2.5 rounded border border-border bg-surface-2 px-4 lg:w-[320px]">
                    <SearchIcon className="size-3.5 text-text-muted" />
                    <span className="sr-only">Pesquisar utilizadores</span>
                    <input
                        type="search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Pesquisar por nome ou email"
                        className="w-full border-0 bg-transparent px-0 py-3 text-sm+ text-text placeholder:text-text-muted focus:ring-0"
                    />
                </label>
                <div role="tablist" aria-label="Filtrar por perfil" className="flex flex-wrap gap-1 self-start rounded border border-border bg-surface p-1">
                    {tabs.map((t) => {
                        const active = (filters.role ?? null) === t.role;

                        return (
                            <button
                                key={t.label}
                                type="button"
                                role="tab"
                                aria-selected={active}
                                onClick={() => visit({ role: t.role, page: null })}
                                className={`rounded-[6px] px-3.5 py-2 text-sm font-medium ${
                                    active ? 'bg-primary font-semibold text-on-primary' : 'text-text-muted hover:text-text'
                                }`}
                            >
                                {t.label}
                            </button>
                        );
                    })}
                </div>
            </div>

            <div className="flex flex-col gap-6 xl:flex-row xl:items-start">
                <div className="min-w-0 flex-1">
                    <div className="overflow-x-auto rounded-frame border border-border bg-surface">
                        <table className="w-full min-w-[640px] text-sm+">
                            <thead>
                                <tr className="border-b border-border bg-surface-2 text-left text-xs font-semibold tracking-label text-text-muted">
                                    <th scope="col" className="px-6 py-3.5">UTILIZADOR</th>
                                    <th scope="col" className="px-4 py-3.5">PERFIL</th>
                                    <th scope="col" className="px-4 py-3.5">ESTADO</th>
                                    <th scope="col" className="px-6 py-3.5">AÇÕES</th>
                                </tr>
                            </thead>
                            <tbody>
                                {users.items.length === 0 && (
                                    <tr>
                                        <td colSpan={4} className="px-6 py-10 text-center text-text-muted">
                                            Nenhum utilizador encontrado.
                                        </td>
                                    </tr>
                                )}
                                {users.items.map((u) => {
                                    const inactive = Boolean(u.deleted_at);

                                    return (
                                        <tr
                                            key={u.id}
                                            className={`border-b border-border last:border-b-0 ${u.id === selectedId ? 'bg-surface-2/60' : ''}`}
                                        >
                                            <td className="px-6 py-3.5">
                                                <div className="flex items-center gap-3.5">
                                                    <Avatar user={u} />
                                                    <span className="flex min-w-0 flex-col">
                                                        <span className="truncate font-semibold text-text">{u.name}</span>
                                                        <span className="truncate text-xs+ text-text-muted">{u.email}</span>
                                                    </span>
                                                </div>
                                            </td>
                                            <td className="px-4 py-3.5">
                                                <StatusBadge label={roleShort[u.role]} variant={roleVariant[u.role]} />
                                            </td>
                                            <td className="px-4 py-3.5">
                                                <StatusBadge label={inactive ? 'Inativo' : 'Ativo'} variant={inactive ? 'muted' : 'outline'} />
                                            </td>
                                            <td className="px-6 py-3.5">
                                                <div className="flex gap-4">
                                                    <button type="button" onClick={() => setSelectedId(u.id)} className="font-medium text-text hover:underline">
                                                        Ver
                                                    </button>
                                                    <button type="button" onClick={() => setEditing(u)} className="text-text-muted hover:text-text">
                                                        Editar
                                                    </button>
                                                    {inactive ? (
                                                        <button type="button" onClick={() => restore(u)} className="text-text-muted hover:text-text">
                                                            Reativar
                                                        </button>
                                                    ) : (
                                                        <button
                                                            type="button"
                                                            onClick={() => setRemoving(u)}
                                                            disabled={u.id === auth.user.id}
                                                            title={u.id === auth.user.id ? 'Não podes remover a tua própria conta' : undefined}
                                                            className="text-text-muted hover:text-text disabled:cursor-not-allowed disabled:opacity-40"
                                                        >
                                                            Remover
                                                        </button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                    {users.last_page > 1 && (
                        <div className="mt-5">
                            <Pagination page={users.current_page} pages={users.last_page} onChange={(p) => visit({ page: p })} />
                        </div>
                    )}
                </div>

                {selected && (
                    <aside aria-labelledby="detalhe-titulo" className="flex flex-col gap-5 rounded-frame border border-border bg-surface p-6 xl:w-[360px] xl:shrink-0">
                        <div className="flex items-center justify-between">
                            <h2 id="detalhe-titulo" className="text-lg font-semibold text-text">
                                Detalhe do utilizador
                            </h2>
                            <button type="button" onClick={() => setSelectedId(null)} aria-label="Fechar detalhe" className="text-text-muted hover:text-text">
                                <CloseIcon className="size-4" />
                            </button>
                        </div>
                        <div className="flex items-center gap-4 border-b border-border pb-5">
                            <Avatar user={selected} size="xl" />
                            <div className="flex min-w-0 flex-col gap-1.5">
                                <p className="truncate text-lg font-semibold text-text">{selected.name}</p>
                                <p className="truncate text-xs+ text-text-muted">{selected.email}</p>
                                <div className="flex gap-2">
                                    <StatusBadge label={roleShort[selected.role]} variant={roleVariant[selected.role]} />
                                    <StatusBadge label={selected.deleted_at ? 'Inativo' : 'Ativo'} variant={selected.deleted_at ? 'muted' : 'outline'} />
                                </div>
                            </div>
                        </div>
                        <dl className="flex flex-col gap-4 border-b border-border pb-5 text-sm+">
                            <div className="flex justify-between gap-4"><dt className="text-text-muted">Telemóvel</dt><dd className="text-right text-text">{selected.phone ?? '—'}</dd></div>
                            <div className="flex justify-between gap-4"><dt className="text-text-muted">NIF</dt><dd className="text-right text-text">{selected.nif ?? '—'}</dd></div>
                            <div className="flex justify-between gap-4"><dt className="text-text-muted">Papel</dt><dd className="text-right text-text">{roleLabels[selected.role]}</dd></div>
                            <div className="flex justify-between gap-4">
                                <dt className="text-text-muted">Registado em</dt>
                                <dd className="text-right text-text">{selected.created_at ? paddedDate(selected.created_at) : '—'}</dd>
                            </div>
                            <div className="flex justify-between gap-4"><dt className="text-text-muted">Cidade</dt><dd className="text-right text-text">{selected.city ?? '—'}</dd></div>
                        </dl>
                        <Button onClick={() => setEditing(selected)} className="w-full">
                            Editar utilizador
                        </Button>
                        {selected.deleted_at ? (
                            <Button variant="outline" onClick={() => restore(selected)} className="w-full">
                                Reativar utilizador
                            </Button>
                        ) : (
                            <Button
                                variant="outline"
                                onClick={() => setRemoving(selected)}
                                disabled={selected.id === auth.user.id}
                                className="w-full"
                            >
                                Remover utilizador
                            </Button>
                        )}
                    </aside>
                )}
            </div>

            <EditUserModal
                key={`edit-${editing?.id ?? 'none'}`}
                user={editing}
                isSelf={editing?.id === auth.user.id}
                onClose={() => setEditing(null)}
                onSaved={reload}
            />
            <RemoveUserModal key={`rm-${removing?.id ?? 'none'}`} user={removing} onClose={() => setRemoving(null)} onDone={reload} />
        </AdminLayout>
    );
}
