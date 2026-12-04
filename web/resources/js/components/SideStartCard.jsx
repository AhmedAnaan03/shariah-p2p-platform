import Alert from './Alert';
import Button from './Button';
import Card from './Card';
import Icon from './Icon';
import TextLink from './TextLink';

const ICONS = { invest: 'hand-coins', borrow: 'bank' };

/**
 * ACCOUNTS-1: a side of an Individual's account that isn't switched on yet: "Start investing" or
 * "Apply for financing". The capability middleware's screen and the dashboard's tile both use it,
 * so they always say the same thing. `start` comes from the server (App\Support\SideStart): the
 * title, a sentence on what switching it on involves, and either the action or a notice saying
 * why it can't be started yet (identity not verified, an application already being reviewed).
 *
 *   <SideStartCard start={start.invest} />
 */
export default function SideStartCard({ start, titleAs = 'h2', className = '' }) {
    const { side, title, description, actionLabel, actionUrl, notice } = start;

    return (
        <Card className={className}>
            <div className="flex flex-col gap-4">
                <span aria-hidden="true" className="flex size-11 items-center justify-center rounded-full bg-accent text-accent-strong">
                    <Icon name={ICONS[side] ?? 'arrow-right'} />
                </span>
                <div className="space-y-2">
                    {titleAs === 'h1' ? <h1 className="text-title-lg text-ink">{title}</h1> : <SideHeading as={titleAs}>{title}</SideHeading>}
                    <p className="max-w-prose text-body text-ink-muted">{description}</p>
                </div>
                {notice ? (
                    <Alert
                        tone={notice.tone}
                        role="note"
                        action={
                            notice.linkUrl && (
                                <TextLink variant="action" href={notice.linkUrl}>
                                    {notice.linkLabel}
                                </TextLink>
                            )
                        }
                    >
                        {notice.message}
                    </Alert>
                ) : (
                    <div>
                        <Button href={actionUrl} iconRight="arrow-right">
                            {actionLabel}
                        </Button>
                    </div>
                )}
            </div>
        </Card>
    );
}

function SideHeading({ as: Heading, children }) {
    return <Heading className="text-title text-ink">{children}</Heading>;
}
