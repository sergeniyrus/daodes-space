// Extends app.json. The environment wins; app.json holds the values for builds without a .env (CI, release).
export default ({ config }) => ({
  ...config,
  extra: {
    ...config.extra,
    posthogProjectToken: process.env.POSTHOG_PROJECT_TOKEN || config.extra?.posthogProjectToken,
    posthogHost: process.env.POSTHOG_HOST || config.extra?.posthogHost,
  },
});
