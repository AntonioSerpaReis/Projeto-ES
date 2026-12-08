import Button from '@/Components/ui/forms/Button';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head } from '@inertiajs/react';

/**
 * Páginas de erro (403, 404, 500, 503) com o layout do site. Sem frame no Figma: usa os tokens.
 */
const messages = {
    403: {
        title: 'Sem permissão',
        text: 'Não tens permissão para aceder a esta página.',
    },
    404: {
        title: 'Página não encontrada',
        text: 'A página que procuras não existe ou ainda não está disponível.',
    },
    500: {
        title: 'Algo correu mal',
        text: 'Ocorreu um erro no servidor. Tenta novamente daqui a pouco.',
    },
    503: {
        title: 'Em manutenção',
        text: 'Estamos a fazer melhorias. Volta daqui a pouco.',
    },
};

export default function Erro({ status }) {
    const { title, text } = messages[status] ?? messages[500];

    return (
        <PublicLayout>
            <Head title={title} />
            <section className="mx-auto flex max-w-site flex-col items-center gap-6 px-5 py-24 text-center md:py-32">
                <p className="text-[64px] font-bold leading-none text-chart-4 md:text-[96px]">{status}</p>
                <h1 className="text-[30px] font-bold text-text md:text-[36px]">{title}</h1>
                <p className="max-w-[480px] text-base text-text-muted">{text}</p>
                <Button href="/">Voltar ao início</Button>
            </section>
        </PublicLayout>
    );
}
