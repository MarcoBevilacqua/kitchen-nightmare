import { useEffect, useState } from 'react';
import { AccessibilityInfo, ActivityIndicator, FlatList, Modal, Pressable, StyleSheet, Text, View } from 'react-native';

import { strings } from '../i18n/it';
import { useProvinces } from '../provinces/hooks';
import { TextField } from './TextField';

type Props = {
  /** The chosen ISTAT code, or null while nothing is chosen. */
  value: string | null;
  /** Called with the ISTAT code of the tapped province. */
  onChange: (code: string) => void;
  error?: string | null;
};

/**
 * A labelled "select" field: tapping it opens a modal with a search box and the province list.
 * The parent owns the selected code (controlled, like TextField); this component loads the list itself.
 */
export function ProvincePicker({ value, onChange, error }: Props) {
  const [open, setOpen] = useState(false);
  const [search, setSearch] = useState('');
  const { data, isPending, isError, refetch } = useProvinces();

  // Announce a new error to screen readers; the effect re-runs only when the message changes.
  useEffect(() => {
    if (error) {
      AccessibilityInfo.announceForAccessibility(error);
    }
  }, [error]);

  const selectedName = data?.find((province) => province.code === value)?.name ?? null;
  const needle = search.trim().toLowerCase();
  const visible = (data ?? []).filter((province) => province.name.toLowerCase().includes(needle));

  function close() {
    setOpen(false);
    setSearch('');
  }

  function choose(code: string) {
    onChange(code);
    close();
  }

  return (
    <View style={styles.container}>
      <Text style={styles.label}>{strings.province.label}</Text>
      <Pressable
        accessibilityRole="button"
        accessibilityLabel={strings.province.label}
        accessibilityValue={selectedName ? { text: selectedName } : undefined}
        onPress={() => setOpen(true)}
        style={[styles.field, error ? styles.fieldError : null]}
      >
        <Text style={selectedName ? styles.value : styles.placeholder}>{selectedName ?? strings.province.placeholder}</Text>
      </Pressable>
      {error ? (
        <Text accessibilityLiveRegion="polite" style={styles.error}>
          {error}
        </Text>
      ) : null}

      <Modal visible={open} animationType="slide" onRequestClose={close}>
        <View style={styles.modal}>
          <TextField label={strings.province.searchLabel} value={search} onChangeText={setSearch} autoCorrect={false} />
          {isPending ? (
            <ActivityIndicator accessibilityLabel={strings.common.loading} />
          ) : isError ? (
            <View style={styles.center}>
              <Text style={styles.error}>{strings.province.loadError}</Text>
              <Pressable accessibilityRole="button" accessibilityLabel={strings.common.retry} onPress={() => refetch()} style={styles.action}>
                <Text style={styles.actionText}>{strings.common.retry}</Text>
              </Pressable>
            </View>
          ) : (
            <FlatList
              data={visible}
              keyExtractor={(province) => province.code}
              keyboardShouldPersistTaps="handled"
              ListEmptyComponent={<Text style={styles.placeholder}>{strings.province.noMatch}</Text>}
              renderItem={({ item }) => (
                <Pressable
                  accessibilityRole="button"
                  accessibilityLabel={item.name}
                  accessibilityState={{ selected: item.code === value }}
                  onPress={() => choose(item.code)}
                  style={styles.row}
                >
                  <Text style={styles.value}>{item.name}</Text>
                </Pressable>
              )}
            />
          )}
          <Pressable accessibilityRole="button" accessibilityLabel={strings.province.close} onPress={close} style={styles.action}>
            <Text style={styles.actionText}>{strings.province.close}</Text>
          </Pressable>
        </View>
      </Modal>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { gap: 6 },
  label: { color: '#1c1c1c', fontSize: 16, fontWeight: '600' },
  field: {
    borderColor: '#767676',
    borderRadius: 8,
    borderWidth: 1,
    justifyContent: 'center',
    minHeight: 48,
    paddingHorizontal: 12,
  },
  fieldError: { borderColor: '#b3261e', borderWidth: 2 },
  value: { color: '#1c1c1c', fontSize: 16 },
  placeholder: { color: '#6b6b6b', fontSize: 16 },
  error: { color: '#b3261e', fontSize: 14 },
  modal: { flex: 1, gap: 16, padding: 20, paddingTop: 48 },
  center: { alignItems: 'center', gap: 12 },
  row: { justifyContent: 'center', minHeight: 48, paddingVertical: 8 },
  action: { alignItems: 'center', justifyContent: 'center', minHeight: 48 },
  actionText: { color: '#1a56b0', fontSize: 16 },
});
