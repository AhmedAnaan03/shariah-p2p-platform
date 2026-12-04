import { useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../components/Alert';
import BulletList from '../../components/BulletList';
import Button from '../../components/Button';
import Card from '../../components/Card';
import Checkbox from '../../components/Checkbox';
import ConfirmDialog from '../../components/ConfirmDialog';
import ContractBadge from '../../components/ContractBadge';
import FormSection from '../../components/FormSection';
import SaveStatus from '../../components/SaveStatus';
import StatusBadge from '../../components/StatusBadge';
import Switch from '../../components/Switch';
import Table from '../../components/Table';
import Textarea from '../../components/Textarea';
import TextLink from '../../components/TextLink';
import { formatDate, formatTime } from '../../lib/format';
import { withReturn } from '../../lib/returnUrl';
import { changeRows, confirmConsequence, CONTRACT_SWITCHES, RULES_COPY, toggle, versionLine } from '../../lib/shariahRules';
import { useUnsavedChangesWarning } from '../../lib/unsavedChanges';

const SAVE_STATUS_ID = 'shariah-rules-save-status';

/**
 * The Shariah rules (PB-32): one card with the current version in its subtitle, a section for
 * the allowed Shariah contracts and one for the prohibited sectors, and, below a divider, the
 * reason and "Save changes". Saving asks for confirmation, listing what changes and the version
 * it creates. Below the card, every version ever saved.
 *
 * "Save changes" stays disabled until a contract or sector differs from the version in force,
 * with a hint saying so; then an "Unsaved changes" badge shows and leaving the page asks first
 * (lib/unsavedChanges.js). The server still refuses a save that changes nothing.
 *
 * After a save that newly prohibits a sector, a card lists the Murabahah and Mudarabah requests
 * already in that sector (waiting for review or live) with links to review them. They are not
 * changed automatically.
 *
 * The history has no ListFilters bar: it is a short table on a settings page (docs/decisions.md).
 */
export default function ShariahRules({ current, sectors, contracts, history, saved, updateUrl }) {
    const { url } = usePage();
    const form = useForm({
        prohibited_sectors: current.prohibited_sectors,
        allowed_contracts: current.allowed_contracts,
        reason: '',
    });
    const [confirming, setConfirming] = useState(false);
    const sectorOrder = sectors.map((sector) => sector.value);
    const changes = changeRows(current, form.data, sectors);
    const dirty = changes.length > 0;
    const nextVersion = current.version + 1;

    useUnsavedChangesWarning(dirty);

    function submit(event) {
        event.preventDefault();
        if (dirty) {
            setConfirming(true);
        }
    }

    function send() {
        form.post(updateUrl, {
            preserveScroll: true,
            onSuccess: () => {
                setConfirming(false);
                form.reset('reason');
            },
            onError: () => setConfirming(false),
        });
    }

    const footer = (
        <div className="space-y-4">
            <Textarea
                id="reason"
                label={RULES_COPY.reasonLabel}
                hint={RULES_COPY.reasonHint}
                maxLength={500}
                value={form.data.reason}
                onChange={(e) => form.setData('reason', e.target.value)}
                error={form.errors.reason}
            />
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                <Button type="submit" disabled={!dirty} loading={form.processing && !confirming} aria-describedby={SAVE_STATUS_ID}>
                    {RULES_COPY.saveLabel}
                </Button>
                <SaveStatus id={SAVE_STATUS_ID} dirty={dirty} hint={RULES_COPY.saveHint} />
            </div>
        </div>
    );

    return (
        <>
            <Alert tone="info" role="note">
                {RULES_COPY.scope} {RULES_COPY.disclaimer}
            </Alert>

            {saved && saved.newly_prohibited.length > 0 && <AffectedRequests saved={saved} returnTo={url} />}

            <form onSubmit={submit} noValidate>
                <Card title={RULES_COPY.cardTitle} description={versionLine(current.version, formatDate(current.saved_at), formatTime(current.saved_at), current.saved_by)} footer={footer}>
                    <div className="space-y-8">
                        {(form.errors.rules || form.errors.allowed_contracts) && (
                            <Alert tone="danger" role="alert">
                                {form.errors.rules ?? form.errors.allowed_contracts}
                            </Alert>
                        )}

                        <FormSection title={RULES_COPY.contractsTitle} description={RULES_COPY.contractsDescription}>
                            <div className="grid gap-5 @bp-md/shell:grid-cols-2">
                                {contracts.map((contract) => {
                                    const on = form.data.allowed_contracts.includes(contract);
                                    const last = on && form.data.allowed_contracts.length === 1;
                                    return (
                                        <Switch
                                            key={contract}
                                            id={`contract-${contract}`}
                                            label={CONTRACT_SWITCHES[contract].label}
                                            description={last ? `${CONTRACT_SWITCHES[contract].description} ${RULES_COPY.lastContract}` : CONTRACT_SWITCHES[contract].description}
                                            checked={on}
                                            disabled={last}
                                            onChange={(value) => form.setData('allowed_contracts', toggle(form.data.allowed_contracts, contract, value, contracts))}
                                        />
                                    );
                                })}
                            </div>
                        </FormSection>

                        <FormSection title={RULES_COPY.sectorsTitle} description={RULES_COPY.sectorsDescription}>
                            <div className="space-y-4">
                                {form.errors.prohibited_sectors && (
                                    <Alert tone="danger" role="alert">
                                        {form.errors.prohibited_sectors}
                                    </Alert>
                                )}
                                <div className="grid gap-x-6 gap-y-3 @bp-sm/shell:grid-cols-2 @bp-lg/shell:grid-cols-3">
                                    {sectors.map((sector) => (
                                        <Checkbox
                                            key={sector.value}
                                            id={`sector-${sector.value}`}
                                            label={sector.label}
                                            checked={form.data.prohibited_sectors.includes(sector.value)}
                                            onChange={(checked) => form.setData('prohibited_sectors', toggle(form.data.prohibited_sectors, sector.value, checked, sectorOrder))}
                                        />
                                    ))}
                                </div>
                            </div>
                        </FormSection>
                    </div>
                </Card>
            </form>

            <ConfirmDialog
                open={confirming}
                onClose={() => setConfirming(false)}
                onConfirm={send}
                title={RULES_COPY.confirmTitle}
                consequence={confirmConsequence(nextVersion)}
                rows={[...changes, ['Reason', form.data.reason || 'Not given yet']]}
                confirmLabel={RULES_COPY.saveLabel}
                loading={form.processing}
            />

            <Card title={RULES_COPY.historyTitle} description={RULES_COPY.historyDescription}>
                <Table
                    caption="Shariah rules versions"
                    stack="wide"
                    rowKey={(row) => row.version}
                    columns={[
                        { key: 'version', label: 'Version', mono: true },
                        { key: 'saved_at', label: 'Saved', mono: true, render: (row) => `${formatDate(row.saved_at)}, ${formatTime(row.saved_at)}` },
                        { key: 'saved_by', label: 'By', render: (row) => row.saved_by ?? 'Platform setup' },
                        { key: 'changes', label: 'Changes', render: (row) => <BulletList items={row.changes} /> },
                        { key: 'reason', label: 'Reason' },
                    ]}
                    rows={history}
                />
            </Card>
        </>
    );
}

/**
 * The Murabahah and Mudarabah requests already in a sector the last save prohibited, or a line
 * saying there are none. Each links to its review page and back here.
 */
function AffectedRequests({ saved, returnTo }) {
    const sectors = saved.newly_prohibited.join(', ');

    if (saved.affected.length === 0) {
        return (
            <Alert tone="success" role="status" title={`Version ${saved.version} newly prohibits ${sectors}`}>
                {RULES_COPY.noneAffected}
            </Alert>
        );
    }

    const count = saved.affected.length === 1 ? '1 request needs' : `${saved.affected.length} requests need`;

    return (
        <Card title={RULES_COPY.affectedTitle} description={`Version ${saved.version} newly prohibits ${sectors}.`}>
            <div className="space-y-5">
                <Alert tone="warning" role="status" title={`${count} your review`}>
                    {RULES_COPY.affectedBody}
                </Alert>
                <Table
                    caption="Shariah requests in a newly prohibited sector"
                    rowKey={(row) => row.id}
                    columns={[
                        {
                            key: 'title',
                            label: 'Request',
                            render: (row) => (
                                <TextLink variant="action" href={withReturn(row.url, returnTo)}>
                                    {row.title}
                                </TextLink>
                            ),
                        },
                        { key: 'business_name', label: 'Business' },
                        { key: 'sector_label', label: 'Sector' },
                        { key: 'contract_type', label: 'Contract', render: (row) => <ContractBadge type={row.contract_type} size="sm" /> },
                        { key: 'status', label: 'Status', render: (row) => <StatusBadge status={row.status} size="sm" /> },
                    ]}
                    rows={saved.affected}
                />
            </div>
        </Card>
    );
}

ShariahRules.layout = { title: 'Shariah rules' };
