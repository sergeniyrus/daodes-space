import React from 'react';
import { Pressable, Text, View } from 'react-native';

type MainTab = 'chats' | 'calls' | 'contacts' | 'stories' | 'settings';
type MainTabStyles = Record<string, any>;

const TABS: Array<{ screen: MainTab; label: string; glyph: string }> = [
  { screen: 'chats', label: 'Чаты', glyph: '◉' },
  { screen: 'calls', label: 'Звонки', glyph: '☎' },
  { screen: 'contacts', label: 'Контакты', glyph: '◎' },
  { screen: 'stories', label: 'Истории', glyph: '◌' },
  { screen: 'settings', label: 'Профиль', glyph: '⚙' },
];

export function MainTabBar({
  screen,
  styles,
  onNavigate,
}: {
  screen: MainTab;
  styles: MainTabStyles;
  onNavigate: (screen: MainTab) => void;
}) {
  return (
    <View style={styles.bottomTabBar} accessibilityRole="tablist">
      {TABS.map(tab => {
        const active = screen === tab.screen;
        return (
          <Pressable
            key={tab.screen}
            style={[styles.bottomTab, active ? styles.bottomTabActive : null]}
            onPress={() => onNavigate(tab.screen)}
            accessibilityRole="tab"
            accessibilityLabel={tab.label}
            accessibilityState={{ selected: active }}
          >
            <Text style={[styles.bottomTabIcon, active ? styles.bottomTabLabelActive : null]}>{tab.glyph}</Text>
            <Text style={[styles.bottomTabLabel, active ? styles.bottomTabLabelActive : null]}>{tab.label}</Text>
            {active ? <View style={styles.bottomTabIndicator} /> : null}
          </Pressable>
        );
      })}
    </View>
  );
}
