/**
 * Compatibility adapter for story envelopes created before device-scoped story
 * keys are introduced. It never reads or writes localStorage or IndexedDB.
 * The recovery private key is unlocked in device-keys.js and held in page memory.
 */
export { loadAccountPrivateKey } from './device-keys.js';
