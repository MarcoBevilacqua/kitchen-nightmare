import { useEffect, useState } from 'react';
import { AccessibilityInfo, ActivityIndicator, FlatList, Modal, Pressable, StyleSheet, Text, View } from 'react-native';

import { strings } from '../i18n/it';
import { useProvinces } from '../provinces/hooks';
import { TextField } from './TextField';
import { useThemeColors } from '../theme/colors';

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
  const colors = useThemeColors();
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
      <Text style={[styles.label, { color: colors.text }]}>{strings.province.label}</Text>
      <Pressable
        accessibilityRole="button"
        accessibilityLabel={strings.province.label}
        accessibilityValue={selectedName ? { text: selectedName } : undefined}
        onPress={() => setOpen(true)}
        style={[styles.field, { borderColor: error ? colors.error : colors.border }, error ? styles.fieldError : null]}
      >
        <Text style={[styles.value, { color: selectedName ? colors.text : colors.placeholder }]}>{selectedName ?? strings.province.placeholder}</Text>
      </Pressable>
      {error ? (
        <Text accessibilityLiveRegion="polite" style={[styles.error, { color: colors.error }]}>
          {error}
        </Text>
      ) : null}

      <Modal visible={open} animationType="slide" onRequestClose={close}>
        {/* A Modal is drawn outside the navigation theme, so it needs its own background. */}
        <View style={[styles.modal, { backgroundColor: colors.background }]}>
          <TextField label={strings.province.searchLabel} value={search} onChangeText={setSearch} autoCorrect={false} />
          {isPending ? (
            <ActivityIndicator accessibilityLabel={strings.common.loading} />
          ) : isError ? (
            <View style={styles.center}>
              <Text style={[styles.error, { color: colors.error }]}>{strings.province.loadError}</Text>
              <Pressable accessibilityRole="button" accessibilityLabel={strings.common.retry} onPress={() => refetch()} style={styles.action}>
                <Text style={[styles.actionText, { color: colors.link }]}>{strings.common.retry}</Text>
              </Pressable>
            </View>
          ) : (
            <FlatList
              data={visible}
              keyExtractor={(province) => province.code}
              keyboardShouldPersistTaps="handled"
              ListEmptyComponent={<Text style={[styles.value, { color: colors.placeholder }]}>{strings.province.noMatch}</Text>}
              renderItem={({ item }) => (
                <Pressable
                  accessibilityRole="button"
                  accessibilityLabel={item.name}
                  accessibilityState={{ selected: item.code === value }}
                  onPress={() => choose(item.code)}
                  style={styles.row}
                >
                  <Text style={[styles.value, { color: colors.text }]}>{item.name}</Text>
                </Pressable>
              )}
            />
          )}
          <Pressable accessibilityRole="button" accessibilityLabel={strings.province.close} onPress={close} style={styles.action}>
            <Text style={[styles.actionText, { color: colors.link }]}>{strings.province.close}</Text>
          </Pressable>
        </View>
      </Modal>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { gap: 6 },
  label: { fontSize: 16, fontWeight: '600' },
  field: {
    borderRadius: 8,
    borderWidth: 1,
    justifyContent: 'center',
    minHeight: 48,
    paddingHorizontal: 12,
  },
  fieldError: { borderWidth: 2 },
  value: { fontSize: 16 },
  error: { fontSize: 14 },
  modal: { flex: 1, gap: 16, padding: 20, paddingTop: 48 },
  center: { alignItems: 'center', gap: 12 },
  row: { justifyContent: 'center', minHeight: 48, paddingVertical: 8 },
  action: { alignItems: 'center', justifyContent: 'center', minHeight: 48 },
  actionText: { fontSize: 16 },
});
