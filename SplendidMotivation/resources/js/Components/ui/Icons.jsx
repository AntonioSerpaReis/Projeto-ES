import bellIcon from '@/../images/icons/bell.svg';
import cartIcon from '@/../images/icons/cart.svg';

// Ícones exportados do Figma (frame Componentes, 11:654).

export function CartIcon({ className = '' }) {
    return <img src={cartIcon} alt="" width={24} height={24} className={`size-6 shrink-0 ${className}`} />;
}

export function BellIcon({ className = '' }) {
    return <img src={bellIcon} alt="" width={24} height={24} className={`size-6 shrink-0 ${className}`} />;
}

/**
 * Ícones de linha da mesma família do Bell/Cart do Figma (24×24, traço 2, pontas redondas).
 * Usam currentColor, por isso herdam a cor do texto (text-muted / text / primary).
 */
function Svg({ className = '', children }) {
    return (
        <svg
            aria-hidden="true"
            width="24"
            height="24"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinecap="round"
            strokeLinejoin="round"
            className={`shrink-0 ${className || 'size-4'}`}
        >
            {children}
        </svg>
    );
}

export const UserIcon = (p) => (
    <Svg {...p}>
        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
        <circle cx="12" cy="7" r="4" />
    </Svg>
);

export const CalendarIcon = (p) => (
    <Svg {...p}>
        <rect x="3" y="4" width="18" height="18" rx="2" />
        <path d="M16 2v4M8 2v4M3 10h18" />
    </Svg>
);

export const ReceiptIcon = (p) => (
    <Svg {...p}>
        <path d="M4 2v20l3-2 3 2 2-2 2 2 3-2 3 2V2l-3 2-3-2-2 2-2-2-3 2Z" />
        <path d="M8 8h8M8 12h8M8 16h5" />
    </Svg>
);

export const CreditCardIcon = (p) => (
    <Svg {...p}>
        <rect x="2" y="5" width="20" height="14" rx="2" />
        <path d="M2 10h20M6 15h4" />
    </Svg>
);

export const BellLineIcon = (p) => (
    <Svg {...p}>
        <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
        <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
    </Svg>
);

export const ShieldIcon = (p) => (
    <Svg {...p}>
        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z" />
    </Svg>
);

export const HelpIcon = (p) => (
    <Svg {...p}>
        <circle cx="12" cy="12" r="10" />
        <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3M12 17h.01" />
    </Svg>
);

export const LogOutIcon = (p) => (
    <Svg {...p}>
        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9" />
    </Svg>
);

export const SparklesIcon = (p) => (
    <Svg {...p}>
        <path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9Z" />
        <path d="M19 3v4M21 5h-4M5 17v4M7 19H3" />
    </Svg>
);

export const DashboardIcon = (p) => (
    <Svg {...p}>
        <rect x="3" y="3" width="7" height="9" rx="1" />
        <rect x="14" y="3" width="7" height="5" rx="1" />
        <rect x="14" y="12" width="7" height="9" rx="1" />
        <rect x="3" y="16" width="7" height="5" rx="1" />
    </Svg>
);

export const BoxIcon = (p) => (
    <Svg {...p}>
        <path d="M21 8 12 3 3 8v8l9 5 9-5Z" />
        <path d="m3 8 9 5 9-5M12 13v8" />
    </Svg>
);

export const WrenchIcon = (p) => (
    <Svg {...p}>
        <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76Z" />
    </Svg>
);

export const ChartIcon = (p) => (
    <Svg {...p}>
        <path d="M3 3v18h18" />
        <path d="M7 15v2M12 10v7M17 6v11" />
    </Svg>
);

export const UsersIcon = (p) => (
    <Svg {...p}>
        <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
        <circle cx="9" cy="7" r="4" />
        <path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" />
    </Svg>
);

export const ClipboardIcon = (p) => (
    <Svg {...p}>
        <rect x="8" y="2" width="8" height="4" rx="1" />
        <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2M9 12h6M9 16h6" />
    </Svg>
);

export const TruckIcon = (p) => (
    <Svg {...p}>
        <path d="M1 3h15v13H1zM16 8h4l3 3v5h-7" />
        <circle cx="5.5" cy="18.5" r="2.5" />
        <circle cx="18.5" cy="18.5" r="2.5" />
    </Svg>
);

export const SearchIcon = (p) => (
    <Svg {...p}>
        <circle cx="11" cy="11" r="8" />
        <path d="m21 21-4.3-4.3" />
    </Svg>
);

export const TrashIcon = (p) => (
    <Svg {...p}>
        <path d="M3 6h18M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2" />
    </Svg>
);

export const EditIcon = (p) => (
    <Svg {...p}>
        <path d="M12 20h9M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z" />
    </Svg>
);

export const MapPinIcon = (p) => (
    <Svg {...p}>
        <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z" />
        <circle cx="12" cy="10" r="3" />
    </Svg>
);

export const CheckIcon = (p) => (
    <Svg {...p}>
        <path d="M20 6 9 17l-5-5" />
    </Svg>
);

export const CheckCircleIcon = (p) => (
    <Svg {...p}>
        <circle cx="12" cy="12" r="10" />
        <path d="m8 12 3 3 5-6" />
    </Svg>
);

export const ClockIcon = (p) => (
    <Svg {...p}>
        <circle cx="12" cy="12" r="10" />
        <path d="M12 6v6l4 2" />
    </Svg>
);

export const TagIcon = (p) => (
    <Svg {...p}>
        <path d="M20.59 13.41 13.42 20.6a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82Z" />
        <path d="M7 7h.01" />
    </Svg>
);

export const AlertIcon = (p) => (
    <Svg {...p}>
        <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z" />
        <path d="M12 9v4M12 17h.01" />
    </Svg>
);

export const InfoIcon = (p) => (
    <Svg {...p}>
        <circle cx="12" cy="12" r="10" />
        <path d="M12 16v-4M12 8h.01" />
    </Svg>
);

export const SendIcon = (p) => (
    <Svg {...p}>
        <path d="M22 2 11 13M22 2l-7 20-4-9-9-4Z" />
    </Svg>
);

export const LockIcon = (p) => (
    <Svg {...p}>
        <rect x="3" y="11" width="18" height="11" rx="2" />
        <path d="M7 11V7a5 5 0 0 1 10 0v4" />
    </Svg>
);

export const CloseIcon = (p) => (
    <Svg {...p}>
        <path d="M18 6 6 18M6 6l12 12" />
    </Svg>
);

export const ArrowLeftIcon = (p) => (
    <Svg {...p}>
        <path d="M19 12H5M12 19l-7-7 7-7" />
    </Svg>
);

export const PhoneIcon = (p) => (
    <Svg {...p}>
        <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.1 9.9a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.9.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92Z" />
    </Svg>
);

export const CameraIcon = (p) => (
    <Svg {...p}>
        <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2Z" />
        <circle cx="12" cy="13" r="4" />
    </Svg>
);

export const PlusIcon = (p) => (
    <Svg {...p}>
        <path d="M12 5v14M5 12h14" />
    </Svg>
);

export const DownloadIcon = (p) => (
    <Svg {...p}>
        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3" />
    </Svg>
);

export const HomeIcon = (p) => (
    <Svg {...p}>
        <path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z" />
        <path d="M9 22V12h6v10" />
    </Svg>
);

export const ActivityIcon = (p) => (
    <Svg {...p}>
        <path d="M22 12h-4l-3 9L9 3l-3 9H2" />
    </Svg>
);

export const ExternalLinkIcon = (p) => (
    <Svg {...p}>
        <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />
        <path d="M15 3h6v6" />
        <path d="M10 14 21 3" />
    </Svg>
);