import React from 'react';
import { Linking, Text, View } from 'react-native';
import { parseFormattedMessage, type MessageFormatToken } from '../message-format';

type Props = { text: string; style: any; quoteStyle: any; codeStyle: any; mentionStyle: any; linkStyle: any };

function Token({ token, style, codeStyle, mentionStyle, linkStyle }: { token: MessageFormatToken; style: any; codeStyle: any; mentionStyle: any; linkStyle: any }) {
  if (token.type === 'link') {
    return <Text style={linkStyle} onPress={() => { void Linking.openURL(token.value).catch(() => {}); }}>{token.value}</Text>;
  }
  if (token.type === 'bold') return <Text style={{ fontWeight: '900' }}>{token.value}</Text>;
  if (token.type === 'italic') return <Text style={{ fontStyle: 'italic' }}>{token.value}</Text>;
  if (token.type === 'strike') return <Text style={{ textDecorationLine: 'line-through' }}>{token.value}</Text>;
  if (token.type === 'code') return <Text style={codeStyle}>{token.value}</Text>;
  if (token.type === 'mention') return <Text style={mentionStyle}>{token.value}</Text>;
  return <Text style={style}>{token.value}</Text>;
}

export default function FormattedMessage({ text, style, quoteStyle, codeStyle, mentionStyle, linkStyle }: Props) {
  return <View>{parseFormattedMessage(text).map((line, index) => (
    <View key={index} style={line.quote ? quoteStyle : undefined}>
      <Text style={style}>{line.tokens.map((token, tokenIndex) => <Token key={tokenIndex} token={token} style={style} codeStyle={codeStyle} mentionStyle={mentionStyle} linkStyle={linkStyle} />)}</Text>
    </View>
  ))}</View>;
}
