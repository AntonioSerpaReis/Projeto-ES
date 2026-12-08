import Button from '@/Components/ui/forms/Button';
import { AlertIcon, CloseIcon, DownloadIcon } from '@/Components/ui/Icons';
import Modal from '@/Components/ui/Modal';
import Toggle from '@/Components/ui/forms/Toggle';
import api, { errorMessage } from '@/lib/api';
import { periodLabel } from '@/lib/dates';
import { router } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Popups do Inventário (Figma 78:1950 / 78:2017 / 78:2089 equipamento; 78:1913 / 80:2077 / 80:2117 categoria).
 * Gravam pela API (POST/PUT/DELETE /api/v1/catalogo e /categorias); as fotos sobem pela rota
 * web admin.inventario.fotos (multipart → medialibrary). Depois de gravar, a página recarrega os dados.
 * Regras: eliminar equipamento só desativa (is_active = 0); categoria com equipamentos → mover antes (409).
 */
export const fieldClasses =
    'w-full rounded border border-border bg-surface-2 px-4 py-3 text-[15px] text-text placeholder:text-text-muted focus:border-text focus:ring-0';
const MAX_PHOTO_BYTES = 5 * 1024 * 1024;

// `flash` também, para não ficar no ecrã um aviso antigo do servidor.
const reloadInventory = () => router.reload({ only: ['stats', 'categories', 'equipment', 'flash'] });

/** Número da reserva como no resto do site (#0418). */
export const reservationNumber = (id) => `#${String(id).padStart(4, '0')}`;

export function Header({ title, subtitle, onClose }) {
    return (
        <div className="flex items-start justify-between gap-4">
            <div className="flex flex-col gap-2">
                <h2 className="text-[22px] font-bold text-text">{title}</h2>
                <p className="text-sm leading-5 text-text-muted">{subtitle}</p>
            </div>
            <button type="button" onClick={onClose} aria-label="Fechar" className="text-text-muted hover:text-text">
                <CloseIcon className="size-5" />
            </button>
        </div>
    );
}

export function Field({ label, error, children, className = '' }) {
    return (
        <label className={`flex flex-col gap-2 ${className}`}>
            <span className="text-sm font-medium text-text-muted">{label}</span>
            {children}
            {error && <span className="text-xs+ text-red-400">{error}</span>}
        </label>
    );
}

export function Warning({ children }) {
    return (
        <p className="flex gap-3 rounded-card border border-border bg-surface-2 px-5 py-4 text-sm leading-5 text-text-muted">
            <AlertIcon className="mt-0.5 size-[18px] shrink-0 text-text" />
            <span>{children}</span>
        </p>
    );
}

export function FormError({ message }) {
    return message ? (
        <p role="alert" className="rounded border border-red-500/60 bg-surface-2 px-4 py-3 text-sm text-text">
            {message}
        </p>
    ) : null;
}

export function Actions({ onClose, label, processing = false, disabled = false }) {
    return (
        <div className="flex flex-col-reverse gap-3 pt-2 sm:flex-row sm:justify-end">
            <Button variant="outline" onClick={onClose} disabled={processing}>
                Cancelar
            </Button>
            <Button type="submit" disabled={disabled || processing}>
                {processing ? 'A guardar…' : label}
            </Button>
        </div>
    );
}

/** Primeiro erro de cada campo devolvido pelo 422 do Laravel. */
export function fieldErrors(error) {
    const errors = error?.response?.data?.errors ?? {};

    return Object.fromEntries(Object.entries(errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v]));
}

const nullable = (value) => (value === '' || value === undefined ? null : value);

function equipmentForm(equipment) {
    return {
        name: equipment?.name ?? '',
        category_id: equipment?.category_id ?? '',
        reference: equipment?.reference ?? '',
        daily_rate: equipment?.daily_rate ?? '',
        security_deposit: equipment?.security_deposit ?? '',
        stock_total: equipment?.stock_total ?? '',
        is_active: equipment ? equipment.is_active : true,
        dimensions: equipment?.dimensions ?? '',
        weight: equipment?.weight ?? '',
        description: equipment?.description ?? '',
    };
}

/** Corpo de POST/PUT /catalogo (EquipmentInput / EquipmentUpdate). */
export function equipmentPayload(form) {
    return {
        name: form.name.trim(),
        category_id: Number(form.category_id),
        reference: nullable(String(form.reference).trim()),
        daily_rate: Number(form.daily_rate),
        security_deposit: form.security_deposit === '' ? 0 : Number(form.security_deposit),
        stock_total: form.stock_total === '' ? 0 : Number(form.stock_total),
        is_active: Boolean(form.is_active),
        dimensions: nullable(String(form.dimensions).trim()),
        weight: form.weight === '' ? null : Number(form.weight),
        description: nullable(String(form.description).trim()),
    };
}

export function EquipmentFormModal({ equipment, categories, show, onClose, onSaved = () => {} }) {
    const editing = Boolean(equipment);
    const [form, setForm] = useState(() => equipmentForm(equipment));
    const [photos, setPhotos] = useState([]);
    const [errors, setErrors] = useState({});
    const [message, setMessage] = useState(null);
    const [processing, setProcessing] = useState(false);

    const set = (key) => (event) => setForm((f) => ({ ...f, [key]: event.target.value }));

    const choosePhotos = (event) => {
        const files = Array.from(event.target.files ?? []);
        const tooBig = files.find((f) => f.size > MAX_PHOTO_BYTES);
        setErrors((e) => ({ ...e, photos: tooBig ? `"${tooBig.name}" tem mais de 5 MB.` : undefined }));
        setPhotos(tooBig ? [] : files);
    };

    const submit = async (event) => {
        event.preventDefault();
        setProcessing(true);
        setErrors({});
        setMessage(null);

        try {
            const payload = equipmentPayload(form);
            const { data } = editing
                ? await api.put(`/catalogo/${equipment.id}`, payload)
                : await api.post('/catalogo', payload);

            if (photos.length > 0) {
                // O equipamento já está gravado; se as fotos falharem, avisa sem perder o resto.
                router.post(route('admin.inventario.fotos', data.id), { photos }, {
                    forceFormData: true,
                    preserveScroll: true,
                    onError: (photoErrors) =>
                        onSaved(`O equipamento foi guardado, mas as fotos não: ${Object.values(photoErrors)[0] ?? 'tenta novamente.'}`),
                });
            } else {
                reloadInventory();
            }

            onSaved(editing ? 'Equipamento atualizado.' : 'Equipamento adicionado ao catálogo.');
            onClose();
        } catch (error) {
            setErrors(fieldErrors(error));
            setMessage(errorMessage(error, 'Não foi possível guardar o equipamento. Tenta novamente.'));
        } finally {
            setProcessing(false);
        }
    };

    return (
        <Modal show={show} onClose={onClose} maxWidth="2xl">
            <form onSubmit={submit} className="flex flex-col gap-5 p-6 sm:p-8">
                <Header
                    title={editing ? 'Editar equipamento' : 'Adicionar equipamento'}
                    subtitle={
                        editing
                            ? 'As alterações aparecem logo no catálogo.'
                            : 'Preenche os dados; o equipamento fica logo disponível no site, na categoria escolhida.'
                    }
                    onClose={onClose}
                />
                <FormError message={message} />
                <Field label="Nome do equipamento" error={errors.name}>
                    <input required maxLength={255} value={form.name} onChange={set('name')} placeholder="Ex.: Coluna Line Array 2000W" className={fieldClasses} />
                </Field>
                <div className="grid gap-5 sm:grid-cols-2">
                    <Field label="Categoria" error={errors.category_id}>
                        <select required value={form.category_id} onChange={set('category_id')} className={fieldClasses}>
                            <option value="" disabled>
                                Selecionar categoria
                            </option>
                            {categories.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Referência" error={errors.reference}>
                        <input maxLength={50} value={form.reference} onChange={set('reference')} placeholder="REF XX-000" className={fieldClasses} />
                    </Field>
                    <Field label="Preço por dia (€)" error={errors.daily_rate}>
                        <input type="number" min="0" step="0.01" required value={form.daily_rate} onChange={set('daily_rate')} placeholder="0,00" className={fieldClasses} />
                    </Field>
                    <Field label="Caução (€)" error={errors.security_deposit}>
                        <input type="number" min="0" step="0.01" value={form.security_deposit} onChange={set('security_deposit')} placeholder="0,00" className={fieldClasses} />
                    </Field>
                    <Field label="Quantidade em stock" error={errors.stock_total}>
                        <input type="number" min="0" step="1" required value={form.stock_total} onChange={set('stock_total')} placeholder="0" className={fieldClasses} />
                    </Field>
                    <Field label="Estado" error={errors.is_active}>
                        <select
                            value={form.is_active ? 'active' : 'inactive'}
                            onChange={(e) => setForm((f) => ({ ...f, is_active: e.target.value === 'active' }))}
                            className={fieldClasses}
                        >
                            <option value="active">Disponível</option>
                            <option value="inactive">Inativo</option>
                        </select>
                    </Field>
                    <Field label="Dimensões (L × A × P)" error={errors.dimensions}>
                        <input maxLength={100} value={form.dimensions} onChange={set('dimensions')} placeholder="0 × 0 × 0 mm" className={fieldClasses} />
                    </Field>
                    <Field label="Peso" error={errors.weight}>
                        <input type="number" min="0" step="0.01" value={form.weight} onChange={set('weight')} placeholder="0 kg" className={fieldClasses} />
                    </Field>
                </div>
                <Field label="Descrição" error={errors.description}>
                    <textarea
                        rows={2}
                        value={form.description}
                        onChange={set('description')}
                        placeholder="Descreve o equipamento e o que está incluído…"
                        className={`${fieldClasses} resize-none`}
                    />
                </Field>
                <label className="flex cursor-pointer flex-col items-center gap-1.5 rounded-card border border-dashed border-border px-6 py-7 text-center hover:bg-surface-2 focus-within:border-text">
                    <DownloadIcon className="size-5 rotate-180 text-text" />
                    <span className="text-sm font-semibold text-text">
                        {photos.length > 0 ? `${photos.length} ${photos.length === 1 ? 'foto selecionada' : 'fotos selecionadas'}` : 'Adicionar fotos'}
                    </span>
                    <span className="text-xs+ text-text-muted">PNG ou JPG · até 5 MB</span>
                    <input type="file" accept="image/png,image/jpeg" multiple onChange={choosePhotos} className="sr-only" />
                </label>
                {errors.photos && <p className="-mt-3 text-xs+ text-red-400">{errors.photos}</p>}
                <Actions onClose={onClose} processing={processing} label={editing ? 'Guardar alterações' : 'Guardar equipamento'} />
            </form>
        </Modal>
    );
}

export function DeleteEquipmentModal({ equipment, onClose, onSaved = () => {} }) {
    const [message, setMessage] = useState(null);
    const [processing, setProcessing] = useState(false);
    const upcoming = equipment?.upcoming_reservations ?? null;

    const submit = async (event) => {
        event.preventDefault();
        setProcessing(true);
        setMessage(null);

        try {
            await api.delete(`/catalogo/${equipment.id}`);
            reloadInventory();
            onSaved('Equipamento desativado com sucesso.');
            onClose();
        } catch (error) {
            setMessage(errorMessage(error, 'Não foi possível eliminar o equipamento. Tenta novamente.'));
        } finally {
            setProcessing(false);
        }
    };

    return (
        <Modal show={equipment !== null} onClose={onClose} maxWidth="lg">
            {equipment && (
                <form onSubmit={submit} className="flex flex-col gap-5 p-6 sm:p-8">
                    <Header
                        title="Eliminar equipamento?"
                        subtitle={`"${equipment.name}" deixa de aparecer no catálogo e não pode ser reservada. As reservas passadas mantêm-se no histórico.`}
                        onClose={onClose}
                    />
                    {upcoming && (
                        <Warning>
                            Este equipamento tem {upcoming.count} {upcoming.count === 1 ? 'reserva futura' : 'reservas futuras'} (
                            {reservationNumber(upcoming.first.id)}, {periodLabel(upcoming.first.start_date, upcoming.first.end_date)}
                            {upcoming.count > 1 ? ', …' : ''}). Cancela ou reatribui {upcoming.count === 1 ? 'a reserva' : 'as reservas'}{' '}
                            antes de eliminar.
                        </Warning>
                    )}
                    <FormError message={message} />
                    <Actions onClose={onClose} processing={processing} disabled={Boolean(upcoming)} label="Eliminar" />
                </form>
            )}
        </Modal>
    );
}

export function CategoryFormModal({ category, show, onClose, onSaved = () => {} }) {
    const editing = Boolean(category);
    const [form, setForm] = useState({
        name: category?.name ?? '',
        description: category?.description ?? '',
        is_visible: category?.is_visible ?? true,
    });
    const [errors, setErrors] = useState({});
    const [message, setMessage] = useState(null);
    const [processing, setProcessing] = useState(false);

    const submit = async (event) => {
        event.preventDefault();
        setProcessing(true);
        setErrors({});
        setMessage(null);

        const payload = { name: form.name.trim(), description: nullable(form.description.trim()), is_visible: form.is_visible };

        try {
            if (editing) {
                await api.put(`/categorias/${category.id}`, payload);
            } else {
                await api.post('/categorias', payload);
            }
            reloadInventory();
            onSaved(editing ? 'Categoria atualizada.' : 'Categoria criada.');
            onClose();
        } catch (error) {
            setErrors(fieldErrors(error));
            setMessage(errorMessage(error, 'Não foi possível guardar a categoria. Tenta novamente.'));
        } finally {
            setProcessing(false);
        }
    };

    return (
        <Modal show={show} onClose={onClose} maxWidth="lg">
            <form onSubmit={submit} className="flex flex-col gap-5 p-6 sm:p-8">
                <Header
                    title={editing ? 'Editar categoria' : 'Criar categoria'}
                    subtitle="Agrupa equipamentos no site (ex.: Som, Iluminação, LED Wall). Aparece nos filtros e na página inicial."
                    onClose={onClose}
                />
                <FormError message={message} />
                <Field label="Nome da categoria" error={errors.name ?? errors.slug}>
                    <input
                        required
                        maxLength={255}
                        value={form.name}
                        onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))}
                        placeholder="Ex.: Som profissional"
                        className={fieldClasses}
                    />
                </Field>
                <Field label="Descrição" error={errors.description}>
                    <textarea
                        rows={2}
                        value={form.description}
                        onChange={(e) => setForm((f) => ({ ...f, description: e.target.value }))}
                        placeholder="Colunas, mesas de mistura e microfones para eventos…"
                        className={`${fieldClasses} resize-none`}
                    />
                </Field>
                <Toggle
                    label="Visível no site"
                    description="Os clientes podem ver e filtrar por esta categoria."
                    checked={form.is_visible}
                    onChange={(value) => setForm((f) => ({ ...f, is_visible: value }))}
                />
                <Actions onClose={onClose} processing={processing} label={editing ? 'Guardar alterações' : 'Criar categoria'} />
            </form>
        </Modal>
    );
}

/**
 * Eliminar categoria: se tiver equipamentos (ativos ou não), move-os primeiro para a categoria escolhida
 * (PUT /catalogo/{id} com o novo category_id) e só depois faz DELETE /categorias/{id}.
 */
export function DeleteCategoryModal({ category, categories, equipment = [], onClose, onSaved = () => {} }) {
    const [target, setTarget] = useState('');
    const [message, setMessage] = useState(null);
    const [processing, setProcessing] = useState(false);
    const others = category ? categories.filter((c) => c.id !== category.id) : [];
    const toMove = category ? equipment.filter((e) => e.category_id === category.id) : [];

    const close = () => {
        setTarget('');
        setMessage(null);
        onClose();
    };

    const submit = async (event) => {
        event.preventDefault();
        setProcessing(true);
        setMessage(null);

        try {
            for (const item of toMove) {
                await api.put(`/catalogo/${item.id}`, { category_id: Number(target) });
            }
            await api.delete(`/categorias/${category.id}`);
            reloadInventory();
            onSaved('Categoria eliminada com sucesso.');
            close();
        } catch (error) {
            reloadInventory();
            setMessage(errorMessage(error, 'Não foi possível eliminar a categoria. Tenta novamente.'));
        } finally {
            setProcessing(false);
        }
    };

    return (
        <Modal show={category !== null} onClose={close} maxWidth="lg">
            {category && (
                <form onSubmit={submit} className="flex flex-col gap-5 p-6 sm:p-8">
                    <Header
                        title={`Eliminar a categoria "${category.name}"?`}
                        subtitle="A categoria deixa de aparecer nos filtros e na página inicial. Os equipamentos não são apagados."
                        onClose={close}
                    />
                    {toMove.length > 0 && (
                        <>
                            <Warning>
                                Esta categoria tem {toMove.length} {toMove.length === 1 ? 'equipamento' : 'equipamentos'}. Escolhe para
                                que categoria os queres mover antes de eliminar.
                            </Warning>
                            <Field label="Mover os equipamentos para">
                                <select required value={target} onChange={(e) => setTarget(e.target.value)} className={fieldClasses}>
                                    <option value="" disabled>
                                        Selecionar categoria
                                    </option>
                                    {others.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        </>
                    )}
                    <FormError message={message} />
                    <Actions
                        onClose={close}
                        processing={processing}
                        disabled={toMove.length > 0 && (target === '' || others.length === 0)}
                        label="Eliminar categoria"
                    />
                </form>
            )}
        </Modal>
    );
}
