// PostHog values are optional build-time environment variables; never commit them.
export default ({ config }) => ({
  ...config,
  extra: {
    ...config.extra,
    posthogProjectToken: process.env.POSTHOG_PROJECT_TOKEN || config.extra?.posthogProjectToken,
    posthogHost: process.env.POSTHOG_HOST || config.extra?.posthogHost,
  },
});
