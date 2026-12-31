import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { ExpoPlugin } from '@callstack/repack-expo/rspack';
import { ReanimatedPlugin } from '@callstack/repack-plugin-reanimated';

const projectRoot = path.dirname(fileURLToPath(import.meta.url));

export default (env) => {
  const {
    entry,
    mode = 'development',
    platform = process.env.PLATFORM,
    devServer,
  } = env;

  if (platform !== 'ios' && platform !== 'android') {
    throw new Error('ExpoPlugin requires PLATFORM=ios or android');
  }

  return {
    context: projectRoot,
    devServer,
    mode,
    name: platform,
    output: {
      clean: true,
      path: path.join(projectRoot, 'build', 'rspack', platform),
      uniqueName: 'deschat-mobile',
    },
    module: {
      parser: {
        javascript: {
          // Metro tolerates optional RN/Expo exports and type-only re-exports
          // used by these upstream packages; Rspack 2 defaults to hard errors.
          exportsPresence: 'warn',
          typeReexportsPresence: 'tolerant-no-check',
        },
      },
    },
    plugins: [
      new ReanimatedPlugin({ unstable_disableTransform: true }),
      new ExpoPlugin({ entry, platform }),
    ],
  };
};
