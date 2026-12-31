const { withAppBuildGradle } = require('@expo/config-plugins');

module.exports = function withDeschatBundledDebug(config) {
  return withAppBuildGradle(config, (modConfig) => {
    const source = modConfig.modResults.contents;
    const reactBlock = /react\s*\{([\s\S]*?)\n\}/m;
    const match = source.match(reactBlock);

    if (!match) {
      throw new Error(
        'DESChat build guard: React Native Gradle react {} block was not found.',
      );
    }

    let body = match[1];
    const setting = /^\s*debuggableVariants\s*=.*$/m;

    if (setting.test(body)) {
      body = body.replace(setting, '    debuggableVariants = []');
    } else {
      body = `\n    debuggableVariants = []${body}`;
    }

    modConfig.modResults.contents = source.replace(
      reactBlock,
      `react {${body}\n}`,
    );

    return modConfig;
  });
};
