import { useForm, usePage } from '@inertiajs/react';
import Button from '../../components/Button';
import Input from '../../components/Input';
import TextLink from '../../components/TextLink';

/**
 * PB-65: "Confirm your password", Laravel's password.confirm step before a sensitive action
 * (Download my data). Once confirmed, the user goes back to what they asked for.
 */
export default function ConfirmPassword() {
    const form = useForm({ password: '' });

    function submit(event) {
        event.preventDefault();
        form.post('/confirm-password', { onFinish: () => form.reset() });
    }

    return (
        <form onSubmit={submit} noValidate className="space-y-5">
            <Input
                id="password"
                type="password"
                label="Password"
                autoComplete="current-password"
                value={form.data.password}
                onChange={(e) => form.setData('password', e.target.value)}
                error={form.errors.password}
            />

            <Button type="submit" loading={form.processing} fullWidth>
                Confirm
            </Button>
        </form>
    );
}

function BackToSettings() {
    const portal = usePage().props.auth?.user?.portal;
    return (
        <TextLink href={portal ? `/${portal}/settings` : '/'} variant="back">
            Back to Settings
        </TextLink>
    );
}

ConfirmPassword.layout = {
    title: 'Confirm your password',
    intro: 'This keeps your personal data safe. Enter your password to continue.',
    footer: <BackToSettings />,
};
