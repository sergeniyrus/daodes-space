import React, { useMemo, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';

type Props = {
  onSelect: (emoji: string) => void;
  onClose: () => void;
};

const GROUPS: Array<{ id: string; label: string; emojis: string }> = [
  { id: 'faces', label: 'Смайлы', emojis: '😀 😃 😄 😁 😆 😅 😂 🙂 🙃 🫠 😉 😊 😇 🥰 😍 🤩 😘 😗 ☺️ 😚 😙 🥲 😋 😛 😜 🤪 😝 🤑 🤗 🤭 🫢 🫣 🤫 🤔 🫡 🤐 🤨 😐 😑 😶 🫥 😏 😒 🙄 😬 😮‍💨 🤥 😌 😔 😪 🤤 😴 😷 🤒 🤕 🤢 🤮 🤧 🥵 🥶 🥴 😵 🤯 🤠 🥳 🥸 😎 🤓 🧐 😕 🫤 😟 🙁 ☹️ 😮 😯 😲 😳 🥺 😦 😧 😨 😰 😥 😢 😭 😱 😖 😣 😞 😓 😩 😫 🥱 😤 😡 😠 🤬 😈 👿 💀 ☠️ 💩 🤡 👹 👺 👻 👽 👾 🤖'.split(' ') },
  { id: 'hands', label: 'Жесты', emojis: '👋 🤚 🖐️ ✋ 🖖 🫱 🫲 🫳 🫴 👌 🤌 🤏 ✌️ 🤞 🫰 🤟 🤘 🤙 👈 👉 👆 🖕 👇 ☝️ 🫵 👍 👎 ✊ 👊 🤛 🤜 👏 🙌 🫶 👐 🤲 🤝 🙏 ✍️ 💅 🤳 💪 🦾 🦿 🦵 🦶 👂 🦻 👃 🧠'.split(' ') },
  { id: 'hearts', label: 'Сердца', emojis: '❤️ 🧡 💛 💚 💙 💜 🖤 🤍 🤎 🩷 🩵 🩶 💔 ❤️‍🔥 ❤️‍🩹 ❣️ 💕 💞 💓 💗 💖 💘 💝 💟'.split(' ') },
  { id: 'animals', label: 'Животные', emojis: '🐶 🐱 🐭 🐹 🐰 🦊 🐻 🐼 🐻‍❄️ 🐨 🐯 🦁 🐮 🐷 🐸 🐵 🙈 🙉 🙊 🐔 🐧 🐦 🐤 🦆 🦅 🦉 🦇 🐺 🐗 🐴 🦄 🐝 🪱 🦋 🐌 🐞 🐜 🪰 🪲 🕷️ 🦂 🐢 🐍 🦎 🦖 🦕 🐙 🦑 🦐 🦞 🦀 🐡 🐠 🐟 🐬 🐳 🦈 🐊'.split(' ') },
  { id: 'food', label: 'Еда', emojis: '🍏 🍎 🍐 🍊 🍋 🍌 🍉 🍇 🍓 🫐 🍈 🍒 🍑 🥭 🍍 🥥 🥝 🍅 🥑 🍆 🥔 🥕 🌽 🌶️ 🫑 🥒 🥬 🥦 🧄 🧅 🍄 🥜 🌰 🍞 🥐 🥖 🫓 🥨 🥯 🧀 🥚 🍳 🧈 🥞 🧇 🥓 🥩 🍗 🍖 🌭 🍔 🍟 🍕 🫔 🌮 🌯 🥙 🧆 🥪 🥗 🍝 🍜 🍲 🍛 🍣 🍱 🥟 🍤 🍙 🍚 🍘 🍥 🥠 🥮 🍢 🍡 🍧 🍨 🍦 🥧 🧁 🍰 🎂 🍮 🍭 🍬 🍫 🍿 🍩 🍪'.split(' ') },
  { id: 'travel', label: 'Путешествия', emojis: '🚗 🚕 🚙 🚌 🚎 🏎️ 🚓 🚑 🚒 🚐 🛻 🚚 🚛 🚜 🏍️ 🛵 🚲 🛴 🚂 ✈️ 🛫 🛬 🚀 🛸 🚁 ⛵ 🚤 🛥️ 🚢 ⚓ 🗺️ 🏝️ 🏖️ 🏕️ 🏜️ 🏔️ ⛰️ 🌋 🗻 🏠 🏡 🏢 🏰 🏯 🗼 🗽 ⛪ 🕌 🛕 ⛩️ 🌅 🌄 🌇 🌃'.split(' ') },
  { id: 'objects', label: 'Предметы', emojis: '⌚ 📱 💻 🖥️ 🖨️ ⌨️ 🖱️ 💽 💾 💿 📷 📸 📹 🎥 📺 📻 🎙️ 🎚️ 🎛️ 🧭 ⏱️ ⏰ ⌛ 🔋 🪫 🔌 💡 🔦 🕯️ 🧯 🛢️ 💸 💵 💴 💶 💷 💳 🧾 💰 🔑 🗝️ 🔒 🔓 🔏 🔐 🔨 🪓 ⛏️ ⚒️ 🛠️ 🗡️ ⚔️ 🔫 🪃 🏹 🛡️ 🔧 🪛 ⚙️ 🗜️ ⚖️ 🦯 🔗 ⛓️ 🧰 🧲 🪜'.split(' ') },
  { id: 'symbols', label: 'Символы', emojis: '🔥 ⭐ 🌟 ✨ ⚡ ☀️ 🌤️ ⛅ 🌈 ☁️ 🌧️ ⛈️ ❄️ ☃️ 💧 🌊 🎉 🎊 🎈 🎁 🏆 🥇 🥈 🥉 ⚽ 🏀 🏈 ⚾ 🎾 🏐 🏉 🎱 🪄 🎯 🎮 🕹️ 🎲 🧩 ♟️ 🎭 🎨 🖌️ 🎼 🎵 🎶 💯 💢 💥 💫 💦 💨 💤 🚀 ❗ ❓ ‼️ ⁉️ ✅ ☑️ ✔️ ❌ ❎ ➕ ➖ ➗ ✖️ ♻️ 🔔 🔕'.split(' ') },
  { id: 'flags', label: 'Флаги', emojis: '🏳️ 🏴 🏁 🚩 🏳️‍🌈 🏳️‍⚧️ 🇷🇺 🇳🇱 🇺🇸 🇬🇧 🇩🇪 🇫🇷 🇮🇹 🇪🇸 🇺🇦 🇵🇱 🇹🇷 🇨🇳 🇯🇵 🇰🇷 🇧🇷 🇮🇳 🇨🇦 🇦🇺 🇧🇾 🇰🇿 🇦🇪 🇸🇦 🇮🇱 🇬🇷 🇨🇭 🇸🇪 🇳🇴 🇫🇮'.split(' ') },
];

export default function EmojiPicker({ onSelect, onClose }: Props) {
  const [activeGroup, setActiveGroup] = useState('faces');
  const [query, setQuery] = useState('');
  const items = useMemo(() => {
    if (query.trim()) return GROUPS.flatMap(group => group.emojis).filter(emoji => emoji.includes(query.trim()));
    return GROUPS.find(group => group.id === activeGroup)?.emojis ?? GROUPS[0].emojis;
  }, [activeGroup, query]);

  return (
    <View style={styles.root}>
      <View style={styles.header}>
        <Text style={styles.title}>Смайлики</Text>
        <Pressable onPress={onClose} hitSlop={10}><Text style={styles.close}>×</Text></Pressable>
      </View>
      <TextInput
        value={query}
        onChangeText={setQuery}
        placeholder="Поиск по эмодзи"
        placeholderTextColor="#8791A7"
        style={styles.search}
      />
      {!query ? (
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.tabs}>
          {GROUPS.map(group => (
            <Pressable key={group.id} onPress={() => setActiveGroup(group.id)} style={[styles.tab, activeGroup === group.id ? styles.tabActive : null]}>
              <Text style={styles.tabText}>{group.label}</Text>
            </Pressable>
          ))}
        </ScrollView>
      ) : null}
      <ScrollView style={styles.list} keyboardShouldPersistTaps="always">
        <View style={styles.grid}>
          {items.map((emoji, index) => (
            <Pressable key={emoji + index} onPress={() => onSelect(emoji)} style={styles.item}>
              <Text style={styles.emoji}>{emoji}</Text>
            </Pressable>
          ))}
        </View>
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  root: { backgroundColor: '#171C28', borderTopWidth: 1, borderColor: '#30394B', paddingHorizontal: 12, paddingTop: 10, paddingBottom: 8, maxHeight: 290 },
  header: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 8 },
  title: { color: '#F3F5FA', fontSize: 13, fontWeight: '800' },
  close: { color: '#D5B46B', fontSize: 26, lineHeight: 28 },
  search: { backgroundColor: '#222A39', borderRadius: 12, paddingHorizontal: 12, paddingVertical: 8, color: '#FFFFFF', marginBottom: 8 },
  tabs: { gap: 6, paddingBottom: 8 },
  tab: { paddingHorizontal: 10, paddingVertical: 6, borderRadius: 14, backgroundColor: '#222A39' },
  tabActive: { backgroundColor: '#3A3540', borderWidth: 1, borderColor: '#D5B46B' },
  tabText: { color: '#DCE2ED', fontSize: 11, fontWeight: '600' },
  list: { minHeight: 130 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'flex-start' },
  item: { width: '12.5%', minHeight: 42, alignItems: 'center', justifyContent: 'center' },
  emoji: { fontSize: 25 },
});