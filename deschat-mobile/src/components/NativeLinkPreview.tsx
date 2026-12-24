import React, { useEffect, useState } from 'react';
import { Image, Linking, Pressable, Text, View } from 'react-native';
import { getLinkPreview, type MessengerLinkPreview } from '../api';

const cache = new Map<string, MessengerLinkPreview | null>();

export default function NativeLinkPreview({ token, url }: { token: string; url: string }) {
  const [preview, setPreview] = useState<MessengerLinkPreview | null>(null);

  useEffect(() => {
    let active = true;
    if (cache.has(url)) {
      setPreview(cache.get(url) ?? null);
      return () => { active = false; };
    }

    void getLinkPreview(token, url).then(value => {
      cache.set(url, value);
      if (active) setPreview(value);
    }).catch(() => {
      cache.set(url, null);
      if (active) setPreview(null);
    });

    return () => { active = false; };
  }, [token, url]);

  if (!preview) return null;

  return (
    <Pressable
      onPress={() => { void Linking.openURL(preview.url).catch(() => {}); }}
      accessibilityRole="link"
      accessibilityLabel={preview.title || preview.domain}
      style={{ marginTop: 8, borderWidth: 1, borderColor: '#34445B', borderRadius: 12, overflow: 'hidden', backgroundColor: '#111B2B' }}
    >
      {preview.image ? (
        <Image source={{ uri: preview.image }} resizeMode="cover" style={{ width: '100%', height: 132 }} />
      ) : null}
      <View style={{ paddingHorizontal: 10, paddingVertical: 9, gap: 4 }}>
        <Text style={{ color: '#42D6C5', fontSize: 11, fontWeight: '700' }}>{preview.domain}</Text>
        <Text style={{ color: '#F1F4FA', fontWeight: '700' }} numberOfLines={2}>{preview.title}</Text>
        {preview.description ? <Text style={{ color: '#AAB5D0', fontSize: 12 }} numberOfLines={3}>{preview.description}</Text> : null}
      </View>
    </Pressable>
  );
}
