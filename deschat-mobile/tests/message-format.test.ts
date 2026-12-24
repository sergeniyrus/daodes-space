import test from 'node:test';
import assert from 'node:assert/strict';
import { parseFormattedMessage } from '../src/message-format';

test('mobile formatting follows web markdown syntax', () => {
  const lines = parseFormattedMessage('**bold** *italic* ~~strike~~ `code` https://daodes.space @sergeniy\\n> quoted line');
  assert.deepEqual(lines[0].tokens.map(token => token.type), ['bold', 'text', 'italic', 'text', 'strike', 'text', 'code', 'text', 'link', 'text', 'mention']);
  assert.equal(lines[1].quote, true);
  assert.equal(lines[1].tokens[0].value, 'quoted line');
});
