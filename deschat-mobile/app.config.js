// PostHog project settings are public client configuration.
module.exports = ({ config }) => ({
  ...config,
  extra: {
    ...config.extra,
    posthogProjectToken: process.env.POSTHOG_PROJECT_TOKEN || config.extra?.posthogProjectToken,
    posthogHost: process.env.POSTHOG_HOST || 'https://eu.i.posthog.com',
  },
});
