import { useId, useState } from 'react';
import { getCountries, getCountryCallingCode, parsePhoneNumber } from 'react-phone-number-input';
import flags from 'react-phone-number-input/flags';

const DEFAULT_COUNTRY = 'PT';

const regionNames = typeof Intl.DisplayNames === 'function' ? new Intl.DisplayNames(['pt-PT'], { type: 'region' }) : null;

function countryName(code) {
    try {
        return regionNames?.of(code) ?? code;
    } catch {
        return code;
    }
}

/** Portugal primeiro, depois os restantes por ordem alfabética (nomes em pt-PT). */
const COUNTRIES = (() => {
    const all = getCountries().map((code) => ({
        code,
        name: countryName(code),
        callingCode: getCountryCallingCode(code),
    }));
    const collator = new Intl.Collator('pt-PT');
    all.sort((a, b) => collator.compare(a.name, b.name));

    return [...all.filter((c) => c.code === DEFAULT_COUNTRY), ...all.filter((c) => c.code !== DEFAULT_COUNTRY)];
})();

/** "+351912345678" → { country: 'PT', national: '912345678' }; null se não for um número internacional reconhecível. */
function parseInternational(text) {
    if (!text.startsWith('+')) {
        return null;
    }
    try {
        const parsed = parsePhoneNumber(text);

        return parsed?.country ? { country: parsed.country, national: parsed.nationalNumber } : null;
    } catch {
        return null;
    }
}

/** Valor guardado → país + número nacional. Números antigos sem indicativo ficam em Portugal. */
export function splitPhone(value) {
    const text = String(value ?? '').trim();

    return parseInternational(text) ?? { country: DEFAULT_COUNTRY, national: text.replace(/^\+/, '') };
}

/**
 * Junta o indicativo e o número nacional: ('PT', '912 345 678') → "+351912345678"; vazio → "".
 * Se o número já vier com "+", é enviado tal como está (o servidor diz se é válido).
 */
export function joinPhone(country, national) {
    const text = String(national ?? '').trim();
    const digits = text.replace(/\D+/g, '');

    if (text.startsWith('+')) {
        return digits ? `+${digits}` : '';
    }

    return digits ? `+${getCountryCallingCode(country)}${digits}` : '';
}

/**
 * Telemóvel com seletor de indicativo por país (Portugal por defeito), com o aspeto do Input (Figma 1:25).
 * O valor devolvido em onChange é o número internacional ("+351912345678"); o servidor valida-o
 * para o país escolhido. Colar um número com "+" no campo muda o país automaticamente.
 */
export default function PhoneInput({ label, value, onChange, error = null, id = null, name, className = '', ...props }) {
    const generatedId = useId();
    const inputId = id ?? generatedId;
    const errorId = `${inputId}-erro`;

    const [initial] = useState(() => splitPhone(value));
    const [country, setCountry] = useState(initial.country);
    const [national, setNational] = useState(initial.national);
    const [lastValue, setLastValue] = useState(value ?? '');

    // O valor mudou por fora (ex.: "Cancelar" faz reset ao formulário): volta a separar país e número.
    if ((value ?? '') !== lastValue) {
        const split = splitPhone(value);
        setCountry(split.country);
        setNational(split.national);
        setLastValue(value ?? '');
    }

    const emit = (next) => {
        setLastValue(next);
        onChange(next);
    };

    const selected = COUNTRIES.find((c) => c.code === country) ?? COUNTRIES[0];
    const Flag = flags[selected.code];

    const changeCountry = (event) => {
        setCountry(event.target.value);
        emit(joinPhone(event.target.value, national));
    };

    const changeNational = (event) => {
        const text = event.target.value;
        const pasted = parseInternational(text.trim().replace(/^00/, '+').replace(/[\s\-().]+/g, ''));

        if (pasted) {
            setCountry(pasted.country);
            setNational(pasted.national);
            emit(joinPhone(pasted.country, pasted.national));

            return;
        }

        // "+" só no início (número internacional ainda a ser escrito); o resto, algarismos e separadores.
        const cleaned = text.replace(/[^\d\s\-().+]/g, '').replace(/(?!^)\+/g, '');
        setNational(cleaned);
        emit(joinPhone(country, cleaned));
    };

    const border = error ? 'border-red-500' : 'border-border';

    return (
        <div className={`flex flex-col gap-2 ${className}`}>
            <label htmlFor={inputId} className="text-sm font-medium text-text-muted">
                {label}
            </label>
            <div className="flex gap-2">
                <div
                    className={`relative flex shrink-0 items-center gap-2 rounded border bg-surface-2 px-3 text-base text-text focus-within:border-text ${border}`}
                >
                    {Flag && <Flag title="" className="h-[14px] w-5 overflow-hidden rounded-[2px]" aria-hidden="true" />}
                    <span>+{selected.callingCode}</span>
                    <svg className="h-4 w-4 text-text-muted" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path
                            fillRule="evenodd"
                            d="M5.23 7.21a.75.75 0 011.06.02L10 11.17l3.71-3.94a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z"
                            clipRule="evenodd"
                        />
                    </svg>
                    <select
                        aria-label="Indicativo do país"
                        value={selected.code}
                        onChange={changeCountry}
                        className="absolute inset-0 cursor-pointer bg-surface-2 text-text opacity-0"
                    >
                        {COUNTRIES.map((c) => (
                            <option key={c.code} value={c.code}>
                                {c.name} (+{c.callingCode})
                            </option>
                        ))}
                    </select>
                </div>
                <input
                    id={inputId}
                    name={name}
                    type="tel"
                    inputMode="tel"
                    autoComplete="tel-national"
                    value={national}
                    onChange={changeNational}
                    aria-invalid={error ? 'true' : undefined}
                    aria-describedby={error ? errorId : undefined}
                    className={`w-full min-w-0 rounded border bg-surface-2 px-4 py-[14px] text-base text-text placeholder:text-text-muted focus:border-text focus:ring-0 ${border}`}
                    {...props}
                />
            </div>
            {error && (
                <p id={errorId} className="text-sm text-red-400">
                    {error}
                </p>
            )}
        </div>
    );
}
