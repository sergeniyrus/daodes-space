/**
 * DAODES Web analytics.
 *
 * PostHog is initialized only after explicit cookie consent. Autocapture,
 * session recording, page-leave capture, surveys and user identification stay off.
 * Only explicitly allowlisted static routes are sent as pageview paths.
 */
(function () {
    'use strict';

    const PROJECT_TOKEN = 'phc_noER5XrZZiGQJue6CazGyeR9zbQRmrkWEEjDknbQdWk9';
    const API_HOST = 'https://eu.i.posthog.com';

    // Exact paths only. Detail pages, IDs, UUIDs, slugs, usernames, query strings
    // and every unknown route collapse to /other rather than leaking identifiers.
    const SAFE_PAGE_PATHS = new Set([
        '/',
        '/home',
        '/team',
        '/white_paper',
        '/news',
        '/offers',
        '/seed',
        '/organizations',
        '/wallet',
        '/tasks',
        '/users',
        '/cookie-policy',
        '/tv1',
        '/tv2',
        '/tv3',
    ]);

    function hasAnalyticsConsent() {
        try {
            const choice = window.localStorage.getItem('cookie_choice');

            // An explicit rejection always wins over a stale server cookie.
            if (choice === 'rejected') return false;
            if (choice === 'accepted') return true;

            return document.cookie.split(';').some((item) => {
                return item.trim() === 'cookie_consent=accepted';
            });
        } catch (_) {
            // If consent state cannot be read, fail closed.
            return false;
        }
    }

    function getSafePagePath(pathname) {
        let normalized = String(pathname || '/') || '/';
        while (normalized.length > 1 && normalized.endsWith('/')) {
            normalized = normalized.slice(0, -1);
        }
        return SAFE_PAGE_PATHS.has(normalized) ? normalized : '/other';
    }

    function stopAnalytics() {
        if (window.posthog && typeof window.posthog.opt_out_capturing === 'function') {
            window.posthog.opt_out_capturing();
        }
    }

    function installPostHogLoader() {
        // Official PostHog browser loader: creates the command queue before
        // loading the EU SDK, so init/capture/opt-out calls are not lost.
        (function (t, e) {
            var o, n, p, r;
            e.__SV || (
                window.posthog = e,
                e._i = [],
                e.init = function (i, s, a) {
                    function g(t, e) {
                        var o = e.split('.');
                        2 == o.length && (t = t[o[0]], e = o[1]);
                        t[e] = function () {
                            t.push([e].concat(Array.prototype.slice.call(arguments, 0)));
                        };
                    }
                    (p = t.createElement('script')).type = 'text/javascript';
                    p.crossOrigin = 'anonymous';
                    p.async = true;
                    p.src = s.api_host.replace('.i.posthog.com', '-assets.i.posthog.com') + '/static/array.js';
                    (r = t.getElementsByTagName('script')[0]).parentNode.insertBefore(p, r);
                    var u = e;
                    void 0 !== a ? u = e[a] = [] : a = 'posthog';
                    u.people = u.people || [];
                    o = 'init capture register register_once register_for_session unregister unregister_for_session getFeatureFlag getFeatureFlagResult isFeatureEnabled reloadFeatureFlags updateEarlyAccessFeatureEnrollment getEarlyAccessFeatures on onFeatureFlags getSurveys getActiveMatchingSurveys renderSurvey canRenderSurvey getNextSurveyStep identify setPersonProperties group resetGroups setGroupPropertiesForFlags resetPersonPropertiesForFlags reset resetGroups get_distinct_id getGroups get_session_id get_session_replay_url alias setGroupPropertiesForFlags captureException opt_in_capturing opt_out_capturing has_opted_in_capturing has_opted_out_capturing clear_opt_in_out_capturing'.split(' ');
                    for (n = 0; n < o.length; n++) g(u, o[n]);
                    e._i.push([i, s, a]);
                },
                e.__SV = 1
            );
        })(document, window.posthog || []);
    }

    function initializePostHogAnalytics() {
        if (!hasAnalyticsConsent()) return;

        if (window.__daodesPostHogInitialized) {
            window.posthog?.opt_in_capturing?.();
            return;
        }

        if (window.__daodesPostHogLoading) return;
        window.__daodesPostHogLoading = true;

        installPostHogLoader();

        if (!window.posthog || typeof window.posthog.init !== 'function') {
            window.__daodesPostHogLoading = false;
            return;
        }

        window.posthog.init(PROJECT_TOKEN, {
            api_host: API_HOST,
            defaults: '2026-08-30',
            autocapture: false,
            capture_pageview: false,
            capture_pageleave: false,
            disable_session_recording: true,
            disable_surveys: true,
            persistence: 'localStorage',
            person_profiles: 'identified_only',
            property_denylist: ['$referrer', '$referring_domain'],
            before_send: function (event) {
                if (!hasAnalyticsConsent()) return null;

                if (event && event.properties) {
                    const safePath = getSafePagePath(window.location.pathname);
                    event.properties.$current_url = window.location.origin + safePath;
                    if ('$pathname' in event.properties) {
                        event.properties.$pathname = safePath;
                    }
                    delete event.properties.$referrer;
                    delete event.properties.$referring_domain;
                }

                return event;
            },
            loaded: function (client) {
                window.__daodesPostHogLoading = false;

                if (!hasAnalyticsConsent()) {
                    client.opt_out_capturing();
                    return;
                }

                client.opt_in_capturing();
                window.__daodesPostHogInitialized = true;

                // Only exact allowlisted paths are visible in analytics.
                const safePath = getSafePagePath(window.location.pathname);
                client.capture('$pageview', {
                    $current_url: window.location.origin + safePath,
                    $pathname: safePath,
                });
            },
        });
    }

    function sanitizeException(error) {
        const source = error instanceof Error ? error : null;
        const safe = new Error('Unhandled application exception');
        const name = source && /^[A-Za-z][A-Za-z0-9_]{0,63}$/.test(source.name)
            ? source.name
            : 'ApplicationError';
        safe.name = name;

        if (source && typeof source.stack === 'string') {
            safe.stack = source.stack
                .split('\n')
                .slice(0, 20)
                .map((line) => line
                    .replace(/\b[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\b/gi, '<id>')
                    .replace(/\/[0-9]{5,}(?=\/|:|$)/g, '/<id>')
                    .replace(/[?#][^\s)]*/g, ''))
                .join('\n');
        }

        return safe;
    }

    function captureEngineeringException(error, component) {
        if (!hasAnalyticsConsent() || !window.posthog || typeof window.posthog.captureException !== 'function') {
            return;
        }

        try {
            const safeComponent = ['browser', 'promise', 'manual'].includes(component) ? component : 'manual';
            const configuredRelease = document.querySelector('meta[name="app-release"]')?.content || 'daodes-web@unknown';
            const safeRelease = /^[A-Za-z0-9._+@-]{1,100}$/.test(configuredRelease) ? configuredRelease : 'daodes-web@unknown';
            window.posthog.captureException(sanitizeException(error), {
                daodes_service: 'daodes-web',
                daodes_component: safeComponent,
                daodes_release: safeRelease,
                daodes_platform: 'web',
            });
        } catch (_) {
            // Telemetry must never interfere with the user's current work.
        }
    }

    // Global handlers observe only uncaught JS errors and rejected promises.
    // They never forward the original message, request data or arbitrary properties.
    window.addEventListener('error', function (event) {
        if (event.error) captureEngineeringException(event.error, 'browser');
    });

    window.addEventListener('unhandledrejection', function (event) {
        captureEngineeringException(event.reason, 'promise');
    });

    window.reportDAODESError = function (error, component) {
        captureEngineeringException(error, component || 'manual');
    };

    window.initializePostHogAnalytics = initializePostHogAnalytics;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializePostHogAnalytics, { once: true });
    } else {
        initializePostHogAnalytics();
    }

    window.addEventListener('storage', function (event) {
        if (event.key !== 'cookie_choice') return;

        if (event.newValue === 'accepted') {
            initializePostHogAnalytics();
        } else if (event.newValue === 'rejected') {
            stopAnalytics();
        }
    });
})();
