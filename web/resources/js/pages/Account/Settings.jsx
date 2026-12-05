import { router, useForm, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import Alert from '../../components/Alert';
import BulletList from '../../components/BulletList';
import Button from '../../components/Button';
import Card from '../../components/Card';
import ChangePasswordForm from '../../components/ChangePasswordForm';
import DescriptionList from '../../components/DescriptionList';
import FormGrid from '../../components/FormGrid';
import Input from '../../components/Input';
import { useShariahSwitch } from '../../components/ModeSwitch';
import SegmentedControl from '../../components/SegmentedControl';
import Switch from '../../components/Switch';
import TextLink from '../../components/TextLink';
import { formatDate } from '../../lib/format';
import { applyMotion } from '../../lib/motion';
import { applyTheme, systemTheme } from '../../lib/theme';

const THEMES = [
    { value: 'light', label: 'Light' },
    { value: 'dark', label: 'Dark' },
    { value: 'system', label: 'System' },
];
const MOTION = [
    { value: 'system', label: 'System' },
    { value: 'on', label: 'On' },
    { value: 'off', label: 'Off' },
];
const SIDEBAR = [
    { value: 'collapsed', label: 'Collapsed' },
    { value: 'expanded', label: 'Expanded' },
];

const save = (url, data) => router.patch(url, data, { preserveScroll: true, preserveState: true });

/**
 * PB-65: Settings, one page per portal, every section the signed-in user's own (SettingsController).
 * Appearance choices apply at once in the browser and are then saved, so the next page is painted
 * with them. After the password is confirmed for Download my data, the server sends the user back
 * here with `download`, and the page starts it.
 */
export default function Settings({ account, appearance, emails, privacy, legal, urls, download }) {
    useEffect(() => {
        if (download) window.location.assign(download);
    }, [download]);

    return (
        <div className="space-y-6">
            <AccountSection account={account} url={urls.phone} />
            <Card title="Security" description="Change your password, or sign out everywhere else.">
                <div id="security" className="space-y-8">
                    <ChangePasswordForm url={urls.password} />
                    <OtherDevices url={urls.otherDevices} />
                </div>
            </Card>
            <AppearanceSection appearance={appearance} url={urls.appearance} />
            <ShariahModeSection />
            <Card title="Notifications" description={emails.always}>
                <div className="space-y-5">
                    {emails.categories.map((category) => (
                        <Switch
                            key={category.key}
                            id={`email_${category.key}`}
                            label={`Email: ${category.label}`}
                            description={category.description}
                            checked={category.email}
                            onChange={(on) => save(urls.notifications, { email: { [category.key]: on } })}
                        />
                    ))}
                </div>
            </Card>
            <PrivacySection privacy={privacy} />
            <Card title="Legal" description="The documents in force, and the versions you accepted.">
                <ul className="space-y-3">
                    {legal.map((doc) => (
                        <li key={doc.slug} className="text-body text-ink">
                            <TextLink href={doc.url}>{doc.title}</TextLink>, version {doc.version}.{' '}
                            <span className="text-ink-muted">
                                {doc.accepted
                                    ? `You accepted version ${doc.accepted.version} on ${formatDate(doc.accepted.date)}${doc.accepted.source === 'backfill' ? ' (recorded for an account opened before consent was recorded)' : ''}.`
                                    : 'Not accepted yet.'}
                            </span>
                        </li>
                    ))}
                </ul>
            </Card>
        </div>
    );
}

function AccountSection({ account, url }) {
    const form = useForm({ phone: account.phone ?? '' });

    return (
        <Card title="Account" description="Your name and email change through KYC, so an administrator can check them.">
            <div className="space-y-6">
                <DescriptionList items={[['Name', account.name], ['Email', account.email]]} />
                {account.kycUrl && (
                    <p className="text-body text-ink-muted">
                        To change them, <TextLink href={account.kycUrl}>go to Update KYC</TextLink>.
                    </p>
                )}
                {account.canEditPhone && (
                    <form
                        noValidate
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.patch(url, { preserveScroll: true });
                        }}
                        className="space-y-4"
                    >
                        <FormGrid>
                            <Input id="phone" label="Phone" hint="Saved at once." autoComplete="tel" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} error={form.errors.phone} />
                        </FormGrid>
                        <Button type="submit" variant="secondary" loading={form.processing}>
                            Save phone
                        </Button>
                    </form>
                )}
            </div>
        </Card>
    );
}

function OtherDevices({ url }) {
    const form = useForm({ password: '' });

    return (
        <form
            noValidate
            onSubmit={(event) => {
                event.preventDefault();
                form.delete(url, { preserveScroll: true, onFinish: () => form.reset() });
            }}
            className="space-y-4"
        >
            <p className="text-body-strong text-ink">Sign out of other devices</p>
            <FormGrid>
                <Input id="other_devices_password" type="password" label="Your password" autoComplete="current-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} error={form.errors.password} />
            </FormGrid>
            <Button type="submit" variant="secondary" loading={form.processing}>
                Sign out of other devices
            </Button>
        </form>
    );
}

/**
 * PB-65: the same toggle as the top bar's (useShariahSwitch: the palette changes at once, then the
 * choice is saved). Administrators have none: their pages are always conventional.
 */
function ShariahModeSection() {
    const shariahSwitch = useShariahSwitch();
    const sme = usePage().props.auth.user?.account_type === 'sme';

    if (!shariahSwitch) {
        return null;
    }

    return (
        <Card title="Shariah mode">
            <Switch
                id="shariah_mode"
                shariah
                label="Shariah mode"
                description={shariahModeHelp(sme)}
                checked={shariahSwitch.mode === 'shariah'}
                onChange={(on) => shariahSwitch.change(on ? 'shariah' : 'conventional')}
            />
        </Card>
    );
}

function shariahModeHelp(sme) {
    const offers = sme
        ? 'A new financing request offers only Murabahah and Mudarabah.'
        : 'The marketplace lists only Murabahah and Mudarabah campaigns, and a new financing request offers only those two contracts.';
    return `Shows the platform in Shariah colours and wording. ${offers} Contracts you already have keep their own terms. The switch at the top of the page does the same. Shariah mode is rule-based and is not a formal Shariah certification.`;
}

function AppearanceSection({ appearance, url }) {
    function theme(value) {
        const system = systemTheme();
        applyTheme(value === 'system' ? system : value);
        save(url, { theme: value, system });
    }
    function motion(value) {
        applyMotion(value);
        save(url, { reduce_motion: value });
    }
    function sidebar(value) {
        document.documentElement.dataset.rail = value;
        save(url, { sidebar: value });
    }

    return (
        <Card title="Appearance">
            <FormGrid>
                <Choice label="Theme" options={THEMES} value={appearance.theme} onChange={theme} />
                <Choice label="Reduce motion" hint="On or off overrides your device's setting." options={MOTION} value={appearance.reduceMotion} onChange={motion} />
                <Choice label="Sidebar on desktop" options={SIDEBAR} value={appearance.sidebar} onChange={sidebar} />
            </FormGrid>
        </Card>
    );
}

function Choice({ label, hint, options, value, onChange }) {
    return (
        <div className="space-y-2">
            <p className="text-small-strong text-ink">{label}</p>
            <SegmentedControl aria-label={label} options={options} value={value} onChange={onChange} />
            {hint && <p className="text-small text-ink-muted">{hint}</p>}
        </div>
    );
}

function PrivacySection({ privacy }) {
    return (
        <Card title="Privacy & data">
            <div className="space-y-6">
                <div className="space-y-3">
                    <p className="text-body text-ink">Download a copy of everything Amanah P2P holds about your account, in one file. You'll be asked for your password first.</p>
                    <Button href={privacy.exportUrl} external variant="secondary" iconLeft="download-simple">
                        Download my data
                    </Button>
                </div>
                {privacy.closure && (
                    <div className="space-y-3">
                        <p className="text-body-strong text-ink">Close your account</p>
                        {privacy.closure.possible ? (
                            <Alert tone="info" role="note">
                                Your account can be closed now. {privacy.closure.how}
                            </Alert>
                        ) : (
                            <Alert tone="warning" role="note" title="Your account can't be closed yet">
                                <BulletList items={privacy.closure.blockers} />
                            </Alert>
                        )}
                        {!privacy.closure.possible && <p className="text-body text-ink-muted">{privacy.closure.how}</p>}
                    </div>
                )}
            </div>
        </Card>
    );
}

Settings.layout = { title: 'Settings' };
