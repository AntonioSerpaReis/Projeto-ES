import Button from '@/Components/ui/Button';
import { AlertIcon, CloseIcon, DownloadIcon } from '@/Components/ui/Icons';
import Modal from '@/Components/ui/Modal';
import Toggle from '@/Components/ui/Toggle';
import { useState } from 'react';

/**
 * Popups do Inventário (Figma 78:1950 / 78:2017 / 78:2089 equipamento; 78:1913 / 80:2077 / 80:2117 categoria).
 * Gravar fica ativo com a API de equipamentos (Fase 2: POST/PUT/DELETE /api/v1/equipamentos e /categorias).
 * Regras: eliminar equipamento só desativa (is_active = 0); categoria com equipamentos → mover antes (409).
 */
const fieldClasses =
    'w-full rounded border border-border bg-surface-2 px-4 py-3 text-[15px] text-text placeholder:text-text-muted focus:border-text focus:ring-0';
const SOON = 'Fica disponível com a API de equipamentos';

function Header({ title, subtitle, onClose }) {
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

function Field({ label, children, className = '' }) {
    return (
        <label className={`flex flex-col gap-2 ${className}`}>
            <span className="text-sm font-medium text-text-muted">{label}</span>
            {children}
        </label>
    );
}

function Warning({ children }) {
    return (
        <p className="flex gap-3 rounded-card border border-border bg-surface-2 px-5 py-4 text-sm leading-5 text-text-muted">
            <AlertIcon className="mt-0.5 size-[18px] shrink-0 text-text" />
            <span>{children}</span>
        </p>
    );
}

function Actions({ onClose, label, disabled = true }) {
    return (
        <div className="flex flex-col-reverse gap-3 pt-2 sm:flex-row sm:justify-end">
            <Button variant="outline" onClick={onClose}>
                Cancelar
            </Button>
            <Button type="submit" disabled={disabled} title={disabled ? SOON : undefined}>
                {label}
            </Button>
        </div>
    );
}

export function EquipmentFormModal({ equipment, categories, show, onClose }) {
    const editing = Boolean(equipment);

    return (
        <Modal show={show} onClose={onClose} maxWidth="2xl">
            <form onSubmit={(e) => e.preventDefault()} className="flex flex-col gap-5 p-6 sm:p-8" key={equipment?.id ?? 'novo'}>
                <Header
                    title={editing ? 'Editar equipamento' : 'Adicionar equipamento'}
                    subtitle={
                        editing
                            ? 'As alterações aparecem logo no catálogo.'
                            : 'Preenche os dados; o equipamento fica logo disponível no site, na categoria escolhida.'
                    }
                    onClose={onClose}
                />
                <Field label="Nome do equipamento">
                    <input required defaultValue={equipment?.name} placeholder="Ex.: Coluna Line Array 2000W" className={fieldClasses} />
                </Field>
                <div className="grid gap-5 sm:grid-cols-2">
                    <Field label="Categoria">
                        <select required defaultValue={equipment?.category_id ?? ''} className={fieldClasses}>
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
                    <Field label="Referência">
                        <input defaultValue={equipment?.reference} placeholder="REF XX-000" className={fieldClasses} />
                    </Field>
                    <Field label="Preço por dia (€)">
                        <input type="number" min="0" step="0.01" required defaultValue={equipment?.daily_rate} placeholder="0,00" className={fieldClasses} />
                    </Field>
                    <Field label="Caução (€)">
                        <input type="number" min="0" step="0.01" defaultValue={equipment?.deposit} placeholder="0,00" className={fieldClasses} />
                    </Field>
                    <Field label="Quantidade em stock">
                        <input type="number" min="0" step="1" required defaultValue={equipment?.stock_total} placeholder="0" className={fieldClasses} />
                    </Field>
                    <Field label="Estado">
                        <select defaultValue={equipment?.status ?? 'available'} className={fieldClasses}>
                            <option value="available">Disponível</option>
                            <option value="maintenance">Em manutenção</option>
                            <option value="inactive">Inativo</option>
                        </select>
                    </Field>
                    <Field label="Dimensões (L × A × P)">
                        <input placeholder="0 × 0 × 0 mm" className={fieldClasses} />
                    </Field>
                    <Field label="Peso">
                        <input placeholder="0 kg" className={fieldClasses} />
                    </Field>
                </div>
                <Field label="Descrição">
                    <textarea rows={2} placeholder="Descreve o equipamento e o que está incluído…" className={`${fieldClasses} resize-none`} />
                </Field>
                <label className="flex cursor-pointer flex-col items-center gap-1.5 rounded-card border border-dashed border-border px-6 py-7 text-center hover:bg-surface-2">
                    <DownloadIcon className="size-5 rotate-180 text-text" />
                    <span className="text-sm font-semibold text-text">Adicionar fotos</span>
                    <span className="text-xs+ text-text-muted">PNG ou JPG · até 5 MB</span>
                    <input type="file" accept="image/png,image/jpeg" multiple className="sr-only" />
                </label>
                <Actions onClose={onClose} label={editing ? 'Guardar alterações' : 'Guardar equipamento'} />
            </form>
        </Modal>
    );
}

export function DeleteEquipmentModal({ equipment, onClose }) {
    return (
        <Modal show={equipment !== null} onClose={onClose} maxWidth="lg">
            {equipment && (
                <form onSubmit={(e) => e.preventDefault()} className="flex flex-col gap-5 p-6 sm:p-8">
                    <Header
                        title="Eliminar equipamento?"
                        subtitle={`"${equipment.name}" deixa de aparecer no catálogo e não pode ser reservada. As reservas passadas mantêm-se no histórico.`}
                        onClose={onClose}
                    />
                    {equipment.future_reservation && (
                        <Warning>
                            Este equipamento tem 1 reserva futura ({equipment.future_reservation}). Cancela ou reatribui a reserva
                            antes de eliminar.
                        </Warning>
                    )}
                    <Actions onClose={onClose} label="Eliminar" />
                </form>
            )}
        </Modal>
    );
}

export function CategoryFormModal({ category, show, onClose }) {
    const editing = Boolean(category);
    const [visible, setVisible] = useState(category?.visible ?? true);

    return (
        <Modal show={show} onClose={onClose} maxWidth="lg">
            <form onSubmit={(e) => e.preventDefault()} className="flex flex-col gap-5 p-6 sm:p-8" key={category?.id ?? 'nova'}>
                <Header
                    title={editing ? 'Editar categoria' : 'Criar categoria'}
                    subtitle="Agrupa equipamentos no site (ex.: Som, Iluminação, LED Wall). Aparece nos filtros e na página inicial."
                    onClose={onClose}
                />
                <Field label="Nome da categoria">
                    <input required defaultValue={category?.name} placeholder="Ex.: Som profissional" className={fieldClasses} />
                </Field>
                <Field label="Descrição">
                    <textarea
                        rows={2}
                        placeholder="Colunas, mesas de mistura e microfones para eventos…"
                        className={`${fieldClasses} resize-none`}
                    />
                </Field>
                <Toggle
                    label="Visível no site"
                    description="Os clientes podem ver e filtrar por esta categoria."
                    checked={visible}
                    onChange={setVisible}
                />
                <Actions onClose={onClose} label={editing ? 'Guardar alterações' : 'Criar categoria'} />
            </form>
        </Modal>
    );
}

export function DeleteCategoryModal({ category, categories, onClose }) {
    const others = category ? categories.filter((c) => c.id !== category.id) : [];

    return (
        <Modal show={category !== null} onClose={onClose} maxWidth="lg">
            {category && (
                <form onSubmit={(e) => e.preventDefault()} className="flex flex-col gap-5 p-6 sm:p-8">
                    <Header
                        title={`Eliminar a categoria "${category.name}"?`}
                        subtitle="A categoria deixa de aparecer nos filtros e na página inicial. Os equipamentos não são apagados."
                        onClose={onClose}
                    />
                    {category.count > 0 && (
                        <>
                            <Warning>
                                Esta categoria tem {category.count} equipamentos. Escolhe para que categoria os queres mover antes
                                de eliminar.
                            </Warning>
                            <Field label="Mover os equipamentos para">
                                <select required defaultValue="" className={fieldClasses}>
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
                    <Actions onClose={onClose} label="Eliminar categoria" />
                </form>
            )}
        </Modal>
    );
}
