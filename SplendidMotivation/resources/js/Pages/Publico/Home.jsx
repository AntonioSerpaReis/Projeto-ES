import Button from '@/Components/ui/forms/Button';
import EquipmentCard from '@/Components/ui/data/EquipmentCard';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link, usePage } from '@inertiajs/react';

/**
 * Página inicial (ecrã 1 · Página Inicial, Figma 2:11).
 * Categorias e destaques vêm da BD; textos e números de marketing são os do mockup.
 */
const stats = [
    { value: '250+', label: 'Equipamentos disponíveis' },
    { value: '120+', label: 'Eventos apoiados' },
    { value: '24/7', label: 'Reservas online' },
    { value: '100%', label: 'Pagamento seguro' },
];

const steps = [
    {
        title: 'Escolhe o equipamento',
        text: 'Filtra por categoria, preço e características técnicas no catálogo.',
    },
    {
        title: 'Seleciona as datas',
        text: 'Vê a disponibilidade em tempo real e evita reservas duplicadas.',
    },
    {
        title: 'Paga e recebe confirmação',
        text: 'Pagamento online seguro e comprovativo enviado automaticamente.',
    },
];

const container = 'mx-auto w-full max-w-site px-5 md:px-10 xl:px-20';

function SectionHeader({ title, subtitle, action = null }) {
    return (
        <div className="flex flex-col gap-6 sm:flex-row sm:items-end sm:justify-between">
            <div className="flex flex-col gap-2">
                <h2 className="text-[30px] font-bold text-text md:text-[36px]">{title}</h2>
                <p className="text-md text-text-muted">{subtitle}</p>
            </div>
            {action}
        </div>
    );
}

const pad = (n) => String(n).padStart(2, '0');

export default function Home({ categories = [], featured = [] }) {
    const { auth } = usePage().props;
    const signupHref = route('login', { screen_hint: 'signup' });

    return (
        <PublicLayout>
            <Head title="Página Inicial" />

            {/* Hero */}
            <section className={`${container} flex flex-col items-center gap-12 py-16 lg:flex-row lg:justify-between lg:py-24`}>
                <div className="flex flex-col items-start gap-7 lg:max-w-[700px]">
                    <p className="text-sm font-semibold tracking-[2.08px] text-text-muted">
                        ALUGUER DE EQUIPAMENTOS AUDIOVISUAIS
                    </p>
                    <h1 className="text-[40px] font-bold leading-[1.12] tracking-[-1.36px] text-text sm:text-[52px] xl:text-[68px] xl:leading-[76px]">
                        Dá vida aos teus eventos com equipamento profissional.
                    </h1>
                    <p className="max-w-[600px] text-[17px] leading-[28px] text-text-muted md:text-[19px] md:leading-[30px]">
                        Som, iluminação, LED walls e decoração. Consulta o catálogo, verifica a disponibilidade em
                        tempo real e reserva online — sem e-mails nem esperas.
                    </p>
                    <div className="flex flex-wrap gap-4">
                        <Button href="/catalogo">Explorar catálogo</Button>
                        <Button variant="outline" href="/orcamento">
                            Pedir orçamento com IA
                        </Button>
                    </div>
                </div>
                {/* Fotografia do Pexels (pexels.com/photo/1105666, licença Pexels), convertida a preto e branco. */}
                <img
                    src="/images/hero-festival.webp"
                    srcSet="/images/hero-festival-sm.webp 560w, /images/hero-festival.webp 1120w"
                    sizes="(min-width: 1024px) 560px, 100vw"
                    width="1120"
                    height="1000"
                    alt="Público de mãos no ar em frente a um palco iluminado num festival"
                    className="h-[320px] w-full rounded-[24px] border border-border object-cover sm:h-[500px] lg:w-[560px] lg:shrink-0"
                />
            </section>

            {/* Estatísticas */}
            <section aria-label="A Splendid Motivation em números" className={`${container} pb-20`}>
                <dl className="grid grid-cols-2 overflow-hidden rounded-frame border border-border bg-surface lg:grid-cols-4">
                    {stats.map((stat, index) => (
                        <div
                            key={stat.label}
                            className={`flex flex-col-reverse gap-1.5 px-8 py-9 ${
                                index > 0 ? 'lg:border-l lg:border-border' : ''
                            } ${index % 2 === 1 ? 'border-l border-border' : ''} ${index > 1 ? 'border-t border-border lg:border-t-0' : ''}`}
                        >
                            <dt className="text-sm+ text-text-muted">{stat.label}</dt>
                            <dd className="text-[36px] font-bold text-text md:text-[44px]">{stat.value}</dd>
                        </div>
                    ))}
                </dl>
            </section>

            {/* Categorias */}
            {categories.length > 0 && (
                <section className={`${container} flex flex-col gap-10 py-16`}>
                    <SectionHeader title="Categorias" subtitle="Tudo o que precisas para montar o teu evento." />
                    <ul className="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                        {categories.map((category, index) => (
                            <li key={category.id}>
                                <Link
                                    href={`/catalogo?categoria=${category.slug}`}
                                    className="flex h-[190px] flex-col justify-between rounded-frame border border-border bg-surface p-6 transition hover:border-text-muted"
                                >
                                    <span className="text-sm+ font-semibold text-text-muted">{pad(index + 1)}</span>
                                    <span className="flex flex-col gap-1.5">
                                        <span className="text-[21px] font-semibold text-text">{category.name}</span>
                                        <span className="whitespace-pre text-sm+ text-text-muted">
                                            {`${category.equipment_count} equipamentos  →`}
                                        </span>
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {/* Em destaque */}
            {featured.length > 0 && (
                <section className={`${container} flex flex-col gap-10 py-16`}>
                    <SectionHeader
                        title="Em destaque"
                        subtitle="Os equipamentos mais procurados esta época."
                        action={
                            <Button variant="outline" href="/catalogo" className="self-start sm:self-auto">
                                Ver todo o catálogo
                            </Button>
                        }
                    />
                    <div className="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                        {featured.map((item) => (
                            <EquipmentCard
                                key={item.id}
                                href={`/catalogo/${item.slug}`}
                                category={item.category}
                                name={item.name}
                                summary={item.summary}
                                dailyRate={item.daily_rate}
                                imageUrl={item.image_url}
                            />
                        ))}
                    </div>
                </section>
            )}

            {/* Como funciona */}
            <section id="como-funciona" className={`${container} flex flex-col gap-10 py-16`}>
                <SectionHeader title="Como funciona" subtitle="Reservar nunca foi tão simples." />
                <ol className="grid gap-6 md:grid-cols-3">
                    {steps.map((step, index) => (
                        <li
                            key={step.title}
                            className="flex flex-col gap-3.5 rounded-frame border border-border bg-surface p-8"
                        >
                            <span aria-hidden="true" className="text-[44px] font-bold text-chart-4">
                                {pad(index + 1)}
                            </span>
                            <h3 className="text-[21px] font-semibold text-text">{step.title}</h3>
                            <p className="text-base leading-6 text-text-muted">{step.text}</p>
                        </li>
                    ))}
                </ol>
            </section>

            {/* Chamada para ação */}
            <section className={`${container} pb-24 pt-16`}>
                <div className="flex flex-col items-start gap-8 rounded-[24px] bg-primary p-8 text-on-primary md:p-16 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex flex-col gap-3">
                        <h2 className="text-[30px] font-bold md:text-[40px]">Pronto para o teu próximo evento?</h2>
                        <p className="text-md+">Cria a tua conta e reserva equipamento em minutos.</p>
                    </div>
                    {auth.user ? (
                        <Link
                            href="/catalogo"
                            className="shrink-0 rounded bg-on-primary px-7 py-4 text-md font-semibold text-primary"
                        >
                            Explorar catálogo
                        </Link>
                    ) : (
                        <a
                            href={signupHref}
                            className="shrink-0 rounded bg-on-primary px-7 py-4 text-md font-semibold text-primary"
                        >
                            Criar conta grátis
                        </a>
                    )}
                </div>
            </section>
        </PublicLayout>
    );
}
