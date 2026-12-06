import { setNonce } from 'get-nonce';

/**
 * PB-44: this page's Content-Security-Policy nonce (App\Http\Middleware\SecurityHeaders), read
 * from the theme script in app.blade.php. The browser hides a nonce from getAttribute() once the
 * page is parsed, but the element's `nonce` property still has it.
 *
 * The CSP allows no inline styles, so the three libraries that add a <style> element at run time
 * are given the nonce: Inertia's progress bar (createInertiaApp's `nonce`), Radix's scroll lock
 * while a dialog is open (react-style-singleton, through get-nonce's setNonce) and Motion's
 * pop-layout exits (MotionConfig's `nonce`, in AppRoot). Undefined outside a browser, and while
 * the Vite dev server runs (no CSP then).
 */
export const CSP_NONCE = typeof document === 'undefined' ? undefined : document.querySelector('script[nonce]')?.nonce || undefined;

if (CSP_NONCE) {
    setNonce(CSP_NONCE);
}
