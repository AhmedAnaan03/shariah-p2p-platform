import { useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../components/Alert';
import BulletList from '../../components/BulletList';
import Button from '../../components/Button';
import Card from '../../components/Card';
import Checkbox from '../../components/Checkbox';
import ConfirmDialog from '../../components/ConfirmDialog';
import ContractBadge from '../../components/ContractBadge';
import StatusBadge from '../../components/StatusBadge';
import Switch from '../../components/Switch';
import Table from '../../components/Table';
import Textarea from '../../components/Textarea';
import TextLink from '../../components/TextLink';
import { formatDate, formatTime } from '../../lib/format';
import { withReturn } from '../../lib/returnUrl';
import { changeRows, CONTRACT_SWITCHES, RULES_COPY, toggle } from '../../lib/shariahRules';

/**
 * The Shariah rules (PB-32): which Shariah contracts new requests may use and which sectors can't
 * use them, saved as a new version with a reason. Saving asks for confirmation, listing what
 * changes. Below the form, every version ever saved.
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
    const nextVersion = current.version + 1;
    const savedBy = current.saved_by ? ` by ${current.saved_by}` : '';

    // Nothing changed: send it anyway, so the server says why it can't be saved.
    function submit(event) {
        event.preventDefault();
        if (changes.length === 0) {
            send();
        } else {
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

    return (
        <>
            <Alert tone="info" role="note">
                {RULES_COPY.scope} {RULES_COPY.disclaimer}
            </Alert>

            {saved && saved.newly_prohibited.length > 0 && <AffectedRequests saved={saved} returnTo={url} />}

            <form onSubmit={submit} noValidate className="space-y-6">
                {(form.errors.rules || form.errors.allowed_contracts) && (
                    <Alert tone="danger" role="alert">
                        {form.errors.rules ?? form.errors.allowed_contracts}
                    </Alert>
                )}

                <div className="grid gap-6 @bp-lg/shell:grid-cols-2">
                    <Card title={RULES_COPY.contractsTitle} description={RULES_COPY.contractsDescription}>
                        <fieldset className="space-y-5">
                            <legend className="sr-only">{RULES_COPY.contractsTitle}</legend>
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
                        </fieldset>
                    </Card>

                    <Card title="Current rules" description={`Version ${current.version}, saved ${formatDate(current.saved_at)} at ${formatTime(current.saved_at)}${savedBy}.`}>
                        <div className="space-y-5">
                            <Textarea
                                id="reason"
                                label={RULES_COPY.reasonLabel}
                                hint={RULES_COPY.reasonHint}
                                maxLength={500}
                                value={form.data.reason}
                                onChange={(e) => form.setData('reason', e.target.value)}
                                error={form.errors.reason}
                            />
                            <Button type="submit" loading={form.processing && !confirming}>
                                {`Save version ${nextVersion}`}
                            </Button>
                        </div>
                    </Card>
                </div>

                <Card title={RULES_COPY.sectorsTitle} description={RULES_COPY.sectorsDescription}>
                    <fieldset className="space-y-4">
                        <legend className="sr-only">{RULES_COPY.sectorsTitle}</legend>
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
                    </fieldset>
                </Card>
            </form>

            <ConfirmDialog
                open={confirming}
                onClose={() => setConfirming(false)}
                onConfirm={send}
                title={`Save version ${nextVersion} of the Shariah rules?`}
                consequence={RULES_COPY.confirmConsequence}
                rows={[...changes, ['Reason', form.data.reason || 'Not given yet']]}
                confirmLabel={`Save version ${nextVersion}`}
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
