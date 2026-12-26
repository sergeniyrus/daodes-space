// Extends app.json with the PostHog settings read from the environment (see .env.example).
// app.json carries the public project token for builds that have no .env file.
module.exports = ({ config }) => ({
  ...config,
  extra: {
    ...config.extra,
    posthogProjectToken: process.env.POSTHOG_PROJECT_TOKEN || config.extra?.posthogProjectToken,
    posthogHost: process.env.POSTHOG_HOST || 'https://eu.i.posthog.com',
  },
});
