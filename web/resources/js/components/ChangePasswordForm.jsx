import { useForm } from '@inertiajs/react';
import Button from './Button';
import FormGrid from './FormGrid';
import Input from './Input';
import { PASSWORD_HINT } from './PasswordHint';

/**
 * Change password (PB-08), in Settings, Security since PB-65: the current password on its own row,
 * then the new one beside its confirmation (FormGrid). All three boxes are cleared after every
 * attempt; passwords are never kept in the page.
 *
 *   <ChangePasswordForm url={urls.password} />
 */
export default function ChangePasswordForm({ url }) {
    const form = useForm({ current_password: '', password: '', password_confirmation: '' });

    function submit(event) {
        event.preventDefault();
        form.put(url, { preserveScroll: true, onFinish: () => form.reset() });
    }

    return (
        <form onSubmit={submit} noValidate className="space-y-5">
            <FormGrid>
                <Input
                    id="current_password"
                    type="password"
                    label="Current password"
                    autoComplete="current-password"
                    value={form.data.current_password}
                    onChange={(e) => form.setData('current_password', e.target.value)}
                    error={form.errors.current_password}
                />
                <FormGrid.NewRow>
                    <Input
                        id="password"
                        type="password"
                        label="New password"
                        autoComplete="new-password"
                        hint={PASSWORD_HINT}
                        value={form.data.password}
                        onChange={(e) => form.setData('password', e.target.value)}
                        error={form.errors.password}
                    />
                </FormGrid.NewRow>
                <Input
                    id="password_confirmation"
                    type="password"
                    label="Confirm new password"
                    autoComplete="new-password"
                    value={form.data.password_confirmation}
                    onChange={(e) => form.setData('password_confirmation', e.target.value)}
                    error={form.errors.password_confirmation}
                />
            </FormGrid>
            <Button type="submit" variant="secondary" loading={form.processing}>
                Change password
            </Button>
        </form>
    );
}
