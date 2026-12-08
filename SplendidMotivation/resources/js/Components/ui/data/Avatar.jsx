/**
 * Avatar circular: fotografia (avatar_url) ou a inicial do nome em fundo branco.
 * Tamanhos do Figma: sm 32 (navbar), md 44 (menu do avatar), lg 56 (menu área pessoal), xl 72 (Perfil).
 */
const sizes = {
    sm: 'size-8 text-sm+',
    md: 'size-11 text-lg',
    lg: 'size-14 text-[22px]',
    xl: 'size-[72px] text-[30px]',
};

export function initialOf(name) {
    return (name ?? '?').trim().charAt(0).toUpperCase() || '?';
}

export const roleLabels = {
    user: 'Cliente particular',
    staff: 'Staff',
    admin: 'Administrador',
};

export default function Avatar({ user, size = 'sm' }) {
    const classes = `${sizes[size]} shrink-0 rounded-full`;

    if (user.avatar_url) {
        return <img src={user.avatar_url} alt="" className={`${classes} object-cover`} />;
    }

    return (
        <span aria-hidden="true" className={`${classes} flex items-center justify-center bg-primary font-bold text-on-primary`}>
            {initialOf(user.name)}
        </span>
    );
}
