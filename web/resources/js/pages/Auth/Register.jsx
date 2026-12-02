import { useForm } from '@inertiajs/react';
import Button from '../../components/Button';
import Input from '../../components/Input';
import { PASSWORD_HINT } from '../../components/PasswordHint';
import RadioCards from '../../components/RadioCards';
import TextLink from '../../components/TextLink';

const ROLE_DESCRIPTIONS = {
    borrower: 'Raise financing for your business or a personal need.',
    investor: 'Fund campaigns and track your returns.',
};

const ROLE_ICONS = { borrower: 'briefcase', investor: 'hand-coins' };

/**
 * Registration form (PB-06). `roles` comes from RegisterController: borrower and investor only.
 * `initialRole` pre-selects one when the visitor came from the landing page's "Start investing"
 * or "Apply for financing" (PB-64); they can still pick the other.
 */
export default function Register({ roles, initialRole = null }) {
    // useForm keeps the field values, the server's errors and a "processing" flag.
    const form = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        role: initialRole ?? '',
    });

    function submit(event) {
        event.preventDefault();
        // On a validation error Laravel redirects back and form.errors is filled in.
        form.post('/register', {
            onFinish: () => form.reset('password', 'password_confirmation'),
        });
    }

    return (
        <>
            {/* noValidate: the server's messages are the ones shown, not the browser's. */}
            <form onSubmit={submit} noValidate className="space-y-5">
                <RadioCards
                    name="role"
                    legend="I want to register as"
                    options={roles.map((role) => ({
                        value: role.name,
                        label: role.label,
                        description: ROLE_DESCRIPTIONS[role.name],
                        icon: ROLE_ICONS[role.name],
                    }))}
                    value={form.data.role}
                    onChange={(value) => form.setData('role', value)}
                    error={form.errors.role}
                />

                <Input
                    id="name"
                    label="Full name"
                    autoComplete="name"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    error={form.errors.name}
                />

                <Input
                    id="email"
                    type="email"
                    label="Email address"
                    autoComplete="email"
                    value={form.data.email}
                    onChange={(e) => form.setData('email', e.target.value)}
                    error={form.errors.email}
                />

                <Input
                    id="password"
                    type="password"
                    label="Password"
                    autoComplete="new-password"
                    hint={PASSWORD_HINT}
                    value={form.data.password}
                    onChange={(e) => form.setData('password', e.target.value)}
                    error={form.errors.password}
                />

                <Input
                    id="password_confirmation"
                    type="password"
                    label="Confirm password"
                    autoComplete="new-password"
                    value={form.data.password_confirmation}
                    onChange={(e) => form.setData('password_confirmation', e.target.value)}
                    error={form.errors.password_confirmation}
                />

                <Button type="submit" loading={form.processing} fullWidth>
                    Create account
                </Button>
            </form>
        </>
    );
}

Register.layout = {
    title: 'Create an account',
    intro: 'Choose how you will use the platform.',
    footer: (
        <>
            Already registered? <TextLink href="/login">Sign in</TextLink>
        </>
    ),
};
