import { Field, Label, Description, Switch } from '@headlessui/react';

/**
 * Preferência com interruptor (Figma 9:895 "Preferência / ..." com "Toggle on/off").
 * Interruptor 44×24: ligado = fundo branco e bola preta; desligado = surface-2 com borda e bola cinzenta.
 */
export default function Toggle({ label, description = null, checked, onChange, disabled = false, badge = null }) {
    return (
        <Field disabled={disabled} className="flex items-center justify-between gap-6 py-1">
            <div className="flex min-w-0 flex-col gap-[3px]">
                <Label className="flex items-center gap-2 text-base font-medium text-text">
                    {label}
                    {badge && (
                        <span className="rounded-full border border-border px-2 py-[3px] text-2xs font-semibold text-text-muted">
                            {badge}
                        </span>
                    )}
                </Label>
                {description && <Description className="text-sm text-text-muted">{description}</Description>}
            </div>
            <Switch
                checked={checked}
                onChange={onChange}
                className={`group relative inline-flex h-6 w-11 shrink-0 items-center rounded-full border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-text focus-visible:ring-offset-2 focus-visible:ring-offset-surface data-[disabled]:cursor-not-allowed data-[disabled]:opacity-60 ${
                    checked ? 'border-primary bg-primary' : 'border-border bg-surface-2'
                }`}
            >
                <span
                    aria-hidden="true"
                    className={`absolute top-1/2 size-[18px] -translate-y-1/2 rounded-full transition-all ${
                        checked ? 'left-[22px] bg-on-primary' : 'left-[3px] bg-text-muted'
                    }`}
                />
            </Switch>
        </Field>
    );
}
