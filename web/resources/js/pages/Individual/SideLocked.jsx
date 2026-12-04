import SideStartCard from '../../components/SideStartCard';

/**
 * ACCOUNTS-1: what an Individual sees on an investing or financing page while that side of their
 * account is off (the capability middleware renders it instead of an error): what switching it
 * on involves and the way to do it, or why it can't be done yet.
 */
export default function SideLocked(start) {
    return (
        <div className="max-w-2xl">
            <SideStartCard start={start} />
        </div>
    );
}

SideLocked.layout = (props) => ({ title: props.title });
