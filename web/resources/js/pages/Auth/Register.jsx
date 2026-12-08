import { useForm } from '@inertiajs/react';
import Button from '../../components/Button';
import Checkbox from '../../components/Checkbox';
import Input from '../../components/Input';
import { PASSWORD_HINT } from '../../components/PasswordHint';
import RadioCards from '../../components/RadioCards';
import TextLink from '../../components/TextLink';

/** Shown when the visitor came from "Apply for financing", where either type can apply. */
export const FINANCING_HINT = 'Individuals can also invest; SMEs can only borrow.';

/**
 * Registration form (PB-06; ACCOUNTS-1: Individual or SME). `accountTypes` comes from
 * RegisterController, each with its description and icon. `initialType` pre-selects Individual
 * when the visitor came from the landing page's "Start investing" (PB-64); they can still pick
 * SME. `intent` is "financing" from "Apply for financing": nothing is pre-selected, the hint
 * explains the choice, and an Individual is taken to Apply for financing once verified.
 * PB-65: the Terms of Use and Privacy Policy must be agreed to (`legal` links them).
 * PB-69: date of birth replaces the "I'm 18 or over" box. The server refuses anyone under 18
 * today in Malé; `latestBirthDate` only keeps the picker from offering those dates.
 */
export const DOB_HINT = 'You must be 18 or over. For a business, the owner or director registering.';

export default function Register({ accountTypes, initialType = null, intent = null, legal = [], latestBirthDate }) {
    // useForm keeps the field values, the server's errors and a "processing" flag.
    const form = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        account_type: initialType ?? '',
        date_of_birth: '',
        intent: intent ?? '',
        terms: false,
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
                    name="account_type"
                    legend="I am registering as"
                    helper={intent === 'financing' ? FINANCING_HINT : undefined}
                    options={accountTypes}
                    value={form.data.account_type}
                    onChange={(value) => form.setData('account_type', value)}
                    error={form.errors.account_type ?? form.errors.intent}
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
                    id="date_of_birth"
                    type="date"
                    label="Date of birth"
                    autoComplete="bday"
                    hint={DOB_HINT}
                    max={latestBirthDate}
                    min="1900-01-02"
                    value={form.data.date_of_birth}
                    onChange={(e) => form.setData('date_of_birth', e.target.value)}
                    error={form.errors.date_of_birth}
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

                {/* PB-65: consent, recorded with the versions in force, the time and the IP address. */}
                <Checkbox
                    id="terms"
                    label="I agree to the Terms and Privacy Policy"
                    description={
                        <>
                            Read the{' '}
                            {legal.map((doc, index) => (
                                <span key={doc.slug}>
                                    {index > 0 && ' and the '}
                                    <TextLink href={doc.url} external target="_blank" rel="noopener">
                                        {doc.title}
                                        <span className="sr-only"> (opens in a new tab)</span>
                                    </TextLink>{' '}
                                    (version {doc.version})
                                </span>
                            ))}
                            .
                        </>
                    }
                    checked={form.data.terms}
                    onChange={(checked) => form.setData('terms', checked)}
                    error={form.errors.terms}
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
