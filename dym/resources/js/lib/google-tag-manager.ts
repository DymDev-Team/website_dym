import { COOKIE_CONSENT_CHANGE_EVENT, hasCookieConsent } from '@/components/site/cookie-consent';

const containerId = 'GTM-P99D2XZQ';

export function initializeGoogleTagManager() {
    const browser = window as Window & { dataLayer?: unknown[] };
    let pageLocation: string | undefined;
    let analyticsGranted = false;
    let loaded = false;
    let lastPage: string | undefined;

    function gtag(..._args: unknown[]) {
        browser.dataLayer?.push(arguments);
    }

    function syncConsent() {
        const granted = Boolean(pageLocation) && hasCookieConsent('analytics');

        if (!loaded && !granted) {
            return;
        }

        if (!loaded) {
            browser.dataLayer ??= [];
            gtag('consent', 'default', {
                analytics_storage: 'granted',
                ad_storage: 'denied',
                ad_user_data: 'denied',
                ad_personalization: 'denied',
            });
            browser.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });

            const script = document.createElement('script');
            script.async = true;
            script.src = `https://www.googletagmanager.com/gtm.js?id=${containerId}`;
            document.head.append(script);
            loaded = true;
        } else if (granted !== analyticsGranted) {
            gtag('consent', 'update', { analytics_storage: granted ? 'granted' : 'denied' });
        }

        analyticsGranted = granted;

        if (!granted) {
            lastPage = undefined;
            return;
        }

        if (lastPage !== pageLocation) {
            browser.dataLayer?.push({ event: 'dym_page_view', page_location: pageLocation });
            lastPage = pageLocation;
        }
    }

    window.addEventListener(COOKIE_CONSENT_CHANGE_EVENT, syncConsent);

    return (path: string) => {
        pageLocation = window.location.origin + path;
        syncConsent();
    };
}
