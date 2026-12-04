import { useForm } from '@inertiajs/react';
import Alert from '../../components/Alert';
import BulletList from '../../components/BulletList';
import Button from '../../components/Button';
import Card from '../../components/Card';
import Checkbox from '../../components/Checkbox';
import TextLink from '../../components/TextLink';

/**
 * ACCOUNTS-1, "Start investing": the capital-at-risk acknowledgement (PB-10; the text comes from
 * App\Support\RiskAcknowledgement, so the audit log records the version shown) and the
 * Shariah-only choice (PB-31), pre-ticked when the visitor chose Shariah on the landing page
 * (PB-64). Accepting switches investing on at once: it is self-declared suitability.
 */
export default function StartInvesting({ acknowledgement, shariahOnly, submitUrl, riskDisclosure }) {
    const form = useForm({ accepted: false, shariah_only: shariahOnly });

    function submit(event) {
        event.preventDefault();
        form.post(submitUrl, { preserveScroll: true });
    }

    return (
        <form onSubmit={submit} noValidate className="space-y-6">
            {/* ACCOUNTS-2: the full content width; on desktop the choice sits beside the risks. */}
            <div className="grid items-start gap-6 @bp-lg/shell:grid-cols-[2fr_1fr]">
                <Card title={acknowledgement.title}>
                    <div className="space-y-6">
                        <BulletList items={acknowledgement.points} />
                        {/* PB-65: accepting records the Risk Disclosure version too. */}
                        {riskDisclosure && (
                            <p className="text-body text-ink-muted">
                                The full{' '}
                                <TextLink href={riskDisclosure.path} external target="_blank" rel="noopener">
                                    Risk Disclosure
                                    <span className="sr-only"> (opens in a new tab)</span>
                                </TextLink>{' '}
                                (version {riskDisclosure.version}) explains each of these. Accepting below accepts it too.
                            </p>
                        )}
                        <Checkbox
                            id="accepted"
                            label={acknowledgement.confirmation}
                            checked={form.data.accepted}
                            onChange={(checked) => form.setData('accepted', checked)}
                            error={form.errors.accepted}
                        />
                    </div>
                </Card>

                <Card title="How you invest">
                    <Checkbox
                        id="shariah_only"
                        label="Shariah-only"
                        description="Show only Murabahah and Mudarabah campaigns, in Shariah wording. You can change this later with the switch at the top of the page."
                        checked={form.data.shariah_only}
                        onChange={(checked) => form.setData('shariah_only', checked)}
                        error={form.errors.shariah_only}
                    />
                </Card>
            </div>

            <Alert tone="info" role="note">
                Academic prototype: all money on this platform is simulated.
            </Alert>

            <Button type="submit" loading={form.processing} iconRight="arrow-right">
                Accept and start investing
            </Button>
        </form>
    );
}

StartInvesting.layout = {
    title: 'Start investing',
    description: 'Read the risks, choose how you invest, and you can invest straight away.',
};
