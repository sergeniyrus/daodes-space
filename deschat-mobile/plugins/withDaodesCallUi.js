const { withAndroidManifest } = require('@expo/config-plugins');

const ACTIVITY = 'space.daodes.chat.callui.IncomingCallActivity';
const RECEIVER = 'space.daodes.chat.callui.CallActionReceiver';
const FULL_SCREEN_PERMISSION = 'android.permission.USE_FULL_SCREEN_INTENT';

function addUnique(items, item, key) {
  const found = items.find(value => value.$?.[key] === item.$[key]);
  if (found) Object.assign(found, item);
  else items.push(item);
}

module.exports = function withDaodesCallUi(config) {
  return withAndroidManifest(config, mod => {
    const manifest = mod.modResults.manifest;
    manifest['uses-permission'] = manifest['uses-permission'] || [];
    addUnique(manifest['uses-permission'], { $: { 'android:name': FULL_SCREEN_PERMISSION } }, 'android:name');

    const application = manifest.application?.[0];
    if (!application) throw new Error('Android application manifest entry is missing.');

    application.activity = application.activity || [];
    addUnique(application.activity, {
      $: {
        'android:name': ACTIVITY,
        'android:exported': 'false',
        'android:excludeFromRecents': 'true',
        'android:launchMode': 'singleTop',
        'android:showWhenLocked': 'true',
        'android:turnScreenOn': 'true',
        'android:theme': '@android:style/Theme.Material.NoActionBar',
      },
    }, 'android:name');

    application.receiver = application.receiver || [];
    addUnique(application.receiver, {
      $: {
        'android:name': RECEIVER,
        'android:exported': 'false',
      },
    }, 'android:name');

    return mod;
  });
};
