export type MessageFormatToken = { type: 'text' | 'bold' | 'italic' | 'strike' | 'code' | 'link' | 'mention'; value: string };
export type MessageFormatLine = { quote: boolean; tokens: MessageFormatToken[] };

const TOKEN_PATTERN = /(\\*\\*[^*\\n]+\\*\\*|~~[^~\\n]+~~|`[^`\\n]+`|\\*[^*\\n]+\\*|https?:\\/\\/[^\\s<>]+|@[a-zA-Z0-9_]{2,32})/g;

export function parseFormattedMessage(source: string): MessageFormatLine[] {
  return String(source ?? '').split('\\n').map(line => {
    const quote = line.startsWith('> ');
    const value = quote ? line.slice(2) : line;
    const tokens: MessageFormatToken[] = [];
    let cursor = 0;
    for (const match of value.matchAll(TOKEN_PATTERN)) {
      const token = match[0];
      const index = match.index ?? 0;
      if (index > cursor) tokens.push({ type: 'text', value: value.slice(cursor, index) });
      if (token.startsWith('**')) tokens.push({ type: 'bold', value: token.slice(2, -2) });
      else if (token.startsWith('~~')) tokens.push({ type: 'strike', value: token.slice(2, -2) });
      else if (token.startsWith('`')) tokens.push({ type: 'code', value: token.slice(1, -1) });
      else if (token.startsWith('*')) tokens.push({ type: 'italic', value: token.slice(1, -1) });
      else if (token.startsWith('@')) tokens.push({ type: 'mention', value: token });
      else tokens.push({ type: 'link', value: token });
      cursor = index + token.length;
    }
    if (cursor < value.length) tokens.push({ type: 'text', value: value.slice(cursor) });
    return { quote, tokens };
  });
}
