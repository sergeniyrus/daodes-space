import { fromByteArray, toByteArray } from 'base64-js';

export const encodeBase64 = (bytes: Uint8Array): string => fromByteArray(bytes);
export const decodeBase64 = (value: string): Uint8Array => toByteArray(value);
