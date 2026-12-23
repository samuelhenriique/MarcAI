import { Form, Link } from '@inertiajs/react';
import { useRef } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { index as agenda } from '@/routes/agenda';

export type ExclusaoDoNegocio = {
    negocio: string;
    dados: {
        usuarios: number;
        profissionais: number;
        clientes: number;
        agendamentos: number;
    };
    /** O que impede a exclusão enquanto não for resolvido. */
    pendencias: { reservas: number; reembolsos: number };
};

const contar = (n: number, um: string, varios: string) =>
    `${n} ${n === 1 ? um : varios}`;

export default function DeleteUser({
    exclusao,
}: {
    exclusao: ExclusaoDoNegocio | null;
}) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const { reservas, reembolsos } = exclusao?.pendencias ?? {
        reservas: 0,
        reembolsos: 0,
    };
    const bloqueada = reservas + reembolsos > 0;

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title="Excluir conta"
                description={
                    exclusao
                        ? `Exclui a sua conta e o negócio ${exclusao.negocio}`
                        : 'Exclui o seu acesso ao painel. O negócio continua'
                }
            />
            <div className="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10">
                <div className="relative space-y-0.5 text-red-600 dark:text-red-100">
                    <p className="font-medium">Atenção</p>
                    <p className="text-sm">
                        {exclusao
                            ? 'A sua conta é a do dono: o negócio inteiro é apagado junto. Não é possível desfazer.'
                            : 'Não é possível desfazer.'}
                    </p>
                </div>

                {bloqueada && (
                    <div
                        className="space-y-1 text-sm"
                        data-test="exclusao-bloqueada"
                    >
                        <p className="font-medium">
                            Antes de excluir, resolva:
                        </p>
                        <ul className="list-disc space-y-1 pl-5">
                            {reservas > 0 && (
                                <li>
                                    {contar(
                                        reservas,
                                        'reserva por vir. Cancele-a',
                                        'reservas por vir. Cancele-as',
                                    )}{' '}
                                    na{' '}
                                    <Link
                                        href={agenda()}
                                        className="font-medium underline underline-offset-4"
                                    >
                                        agenda
                                    </Link>
                                    , para os clientes serem avisados.
                                </li>
                            )}
                            {reembolsos > 0 && (
                                <li>
                                    {contar(
                                        reembolsos,
                                        'sinal por devolver',
                                        'sinais por devolver',
                                    )}
                                    . A devolução é automática; se demorar,
                                    faça-a pelo painel do Mercado Pago.
                                </li>
                            )}
                        </ul>
                    </div>
                )}

                <Dialog>
                    <DialogTrigger asChild>
                        <Button
                            variant="destructive"
                            disabled={bloqueada}
                            data-test="delete-user-button"
                        >
                            Excluir conta
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogTitle>
                            {exclusao
                                ? `Excluir a conta e o negócio ${exclusao.negocio}?`
                                : 'Excluir a sua conta?'}
                        </DialogTitle>
                        <DialogDescription>
                            {exclusao
                                ? 'Tudo isto será apagado para sempre. Digite a sua senha para confirmar.'
                                : 'Você perde o acesso ao painel para sempre. O negócio e a agenda continuam. Digite a sua senha para confirmar.'}
                        </DialogDescription>

                        {exclusao && (
                            <ul
                                className="list-disc space-y-1 pl-5 text-sm"
                                data-test="dados-apagados"
                            >
                                <li>
                                    A página pública, os serviços e as
                                    configurações
                                </li>
                                <li>
                                    {contar(
                                        exclusao.dados.profissionais,
                                        'profissional',
                                        'profissionais',
                                    )}
                                    {exclusao.dados.usuarios > 0 &&
                                        ` e o acesso de ${contar(exclusao.dados.usuarios, 'outra pessoa', 'outras pessoas')} ao painel`}
                                </li>
                                <li>
                                    {contar(
                                        exclusao.dados.clientes,
                                        'cliente',
                                        'clientes',
                                    )}
                                </li>
                                <li>
                                    {contar(
                                        exclusao.dados.agendamentos,
                                        'agendamento',
                                        'agendamentos',
                                    )}
                                    , com o histórico de pagamentos
                                </li>
                            </ul>
                        )}

                        <Form
                            {...ProfileController.destroy.form()}
                            options={{
                                preserveScroll: true,
                            }}
                            onError={() => passwordInput.current?.focus()}
                            resetOnSuccess
                            className="space-y-6"
                        >
                            {({ resetAndClearErrors, processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label
                                            htmlFor="password"
                                            className="sr-only"
                                        >
                                            Senha
                                        </Label>

                                        <PasswordInput
                                            id="password"
                                            name="password"
                                            ref={passwordInput}
                                            placeholder="Senha"
                                            autoComplete="current-password"
                                        />

                                        <InputError message={errors.password} />
                                        <InputError message={errors.negocio} />
                                    </div>

                                    <DialogFooter className="gap-2">
                                        <DialogClose asChild>
                                            <Button
                                                variant="secondary"
                                                onClick={() =>
                                                    resetAndClearErrors()
                                                }
                                            >
                                                Cancelar
                                            </Button>
                                        </DialogClose>

                                        <Button
                                            variant="destructive"
                                            disabled={processing}
                                            asChild
                                        >
                                            <button
                                                type="submit"
                                                data-test="confirm-delete-user-button"
                                            >
                                                Excluir conta
                                            </button>
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            </div>
        </div>
    );
}
