import Button from '../components/Button';

/**
 * The error pages: 403, 404, 419 (an expired page), 500 and 503 (App\Support\ErrorPages). app.jsx
 * puts it in the portal layout for someone signed in, and in the sign-in pages' layout
 * otherwise; either way the title and message come through the layout, and the page itself is
 * the one link back: the portal's overview, the home page, or (419) the page the form was on.
 */
export default function ErrorPage({ link }) {
    return (
        <div>
            <Button href={link.href} variant="secondary" iconLeft="arrow-left">
                {link.label}
            </Button>
        </div>
    );
}

// PortalLayout reads title and description; AuthLayout reads title and intro.
ErrorPage.layout = (props) => ({ title: props.title, description: props.message, intro: props.message });
