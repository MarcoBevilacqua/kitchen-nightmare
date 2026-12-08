import { TextField, type TextFieldProps } from './TextField';

type Props = Omit<
  TextFieldProps,
  'keyboardType' | 'autoComplete' | 'textContentType' | 'maxLength' | 'secureTextEntry' | 'accessory'
>;

/** Keeps digits only and at most 6 of them: handles pasted "123 456" or "codice: 123456". */
function sanitiseCode(text: string): string {
  return text.replace(/\D/g, '').slice(0, 6);
}

/** 6-digit code input: numeric keyboard and the one-time-code suggestion from the email on iOS/Android. */
export function CodeField({ onChangeText, ...fieldProps }: Props) {
  return (
    <TextField
      {...fieldProps}
      onChangeText={(text) => onChangeText?.(sanitiseCode(text))}
      keyboardType="number-pad"
      autoComplete="one-time-code"
      textContentType="oneTimeCode"
      maxLength={6}
    />
  );
}
