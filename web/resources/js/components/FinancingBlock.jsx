import Alert from './Alert';
import Button from './Button';

/**
 * Why a financing request can't be made yet, and a button straight to the missing step
 * (fix/financing-gate). `blocked` comes from the server (App\Support\FinancingGate):
 * `{ state, message, action: { label, href } | null }`. The request list and the new-request page
 * both use it, so they always name the same step. `action` is null only when there is nothing the
 * user can do themselves (an account restricted as under 18: an administrator contacts them).
 *
 *   <FinancingBlock blocked={blocked} />
 */
export default function FinancingBlock({ blocked, tone = 'info', title = 'You can’t submit a request yet' }) {
    return (
        <Alert
            tone={tone}
            role="note"
            title={title}
            action={
                blocked.action && (
                    <Button href={blocked.action.href} variant="secondary" size="sm" iconRight="arrow-right">
                        {blocked.action.label}
                    </Button>
                )
            }
        >
            {blocked.message}
        </Alert>
    );
}
