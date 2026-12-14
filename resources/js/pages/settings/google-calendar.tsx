import { Form, Head } from '@inertiajs/react';
import { CalendarCheck2, CalendarDays, TriangleAlert } from 'lucide-react';
import GoogleCalendarController from '@/actions/App/Http/Controllers/Settings/GoogleCalendarController';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { edit as editGoogleCalendar } from '@/routes/google-calendar';

type Props = {
    /** GOOGLE_CLIENT_ID e GOOGLE_CLIENT_SECRET preenchidos no .env */
    configurado: boolean;
    conta: { email: string; conectada_em: string | null } | null;
    /** O profissional ligado a este usuário (os agendamentos dele vão para o Google). */
    profissional: string | null;
    /** O endereço que precisa estar cadastrado no Google Cloud. */
    enderecoDeRetorno: string;
};

export default function GoogleCalendar({
    configurado,
    conta,
    profissional,
    enderecoDeRetorno,
}: Props) {
    return (
        <>
            <Head title="Google Calendar" />

            <h1 className="sr-only">Google Calendar</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Google Calendar"
                    description="Seus agendamentos aparecem na sua agenda do Google, e o que estiver ocupado lá deixa de aparecer como livre na página pública."
                />

                {!profissional && (
                    <Aviso>
                        Seu usuário não está ligado a um cadastro de
                        profissional. Você pode conectar, mas nenhum agendamento
                        vai para o Google até alguém ligar o seu usuário a um
                        profissional.
                    </Aviso>
                )}

                {conta ? (
                    <div className="space-y-4">
                        <div
                            className="flex items-start gap-3 rounded-lg border p-4"
                            data-test="conta-conectada"
                        >
                            <CalendarCheck2 className="mt-0.5 size-5 shrink-0 text-green-600 dark:text-green-500" />
                            <div className="text-sm">
                                <p className="font-medium">
                                    Conectado como {conta.email}
                                </p>
                                <p className="mt-1 text-muted-foreground">
                                    {profissional
                                        ? `Os agendamentos de ${profissional} vão para a agenda principal desta conta.`
                                        : 'Os eventos vão para a agenda principal desta conta.'}{' '}
                                    Ao cancelar ou remarcar, o evento muda
                                    junto.
                                </p>
                            </div>
                        </div>

                        <Form {...GoogleCalendarController.desconectar.form()}>
                            {({ processing }) => (
                                <Button
                                    variant="outline"
                                    disabled={processing}
                                    data-test="desconectar-google"
                                >
                                    Desconectar
                                </Button>
                            )}
                        </Form>
                        <p className="text-xs text-muted-foreground">
                            Os eventos já criados continuam no Google; os
                            próximos agendamentos não vão mais.
                        </p>
                    </div>
                ) : configurado ? (
                    <Form {...GoogleCalendarController.conectar.form()}>
                        {({ processing }) => (
                            <Button
                                disabled={processing}
                                data-test="conectar-google"
                            >
                                <CalendarDays />
                                Conectar Google Calendar
                            </Button>
                        )}
                    </Form>
                ) : (
                    <Aviso>
                        A conexão com o Google ainda não foi configurada neste
                        servidor. Preencha <code>GOOGLE_CLIENT_ID</code> e{' '}
                        <code>GOOGLE_CLIENT_SECRET</code> no <code>.env</code>,
                        com{' '}
                        <code className="break-all">{enderecoDeRetorno}</code>{' '}
                        cadastrado como URI de redirecionamento no Google Cloud
                        (veja o README).
                    </Aviso>
                )}
            </div>
        </>
    );
}

function Aviso({ children }: { children: React.ReactNode }) {
    return (
        <div className="flex gap-3 rounded-lg border border-amber-500/40 bg-amber-500/10 p-4 text-sm">
            <TriangleAlert className="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-500" />
            <p>{children}</p>
        </div>
    );
}

GoogleCalendar.layout = {
    breadcrumbs: [
        {
            title: 'Google Calendar',
            href: editGoogleCalendar(),
        },
    ],
};
