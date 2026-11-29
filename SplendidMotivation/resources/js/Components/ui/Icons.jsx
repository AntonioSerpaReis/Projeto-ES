import bellIcon from '@/../images/icons/bell.svg';
import cartIcon from '@/../images/icons/cart.svg';

// Ícones exportados do Figma (frame Componentes, 11:654).

export function CartIcon({ className = '' }) {
    return <img src={cartIcon} alt="" width={24} height={24} className={`size-6 shrink-0 ${className}`} />;
}

export function BellIcon({ className = '' }) {
    return <img src={bellIcon} alt="" width={24} height={24} className={`size-6 shrink-0 ${className}`} />;
}
