import { Link, Stack } from 'expo-router';
import { useEffect, useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet, Text } from 'react-native';

import { ApiError } from '../../api/client';
import { formErrorMessage } from '../../api/errors';
import { useRegister } from '../../auth/hooks';
import { ConsentCheckbox } from '../../components/ConsentCheckbox';
import { FormMessage } from '../../components/FormMessage';
import { PasswordField } from '../../components/PasswordField';
import { ProvincePicker } from '../../components/ProvincePicker';
import { PasswordRulesHint } from '../../components/PasswordRulesHint';
import { SubmitButton } from '../../components/SubmitButton';
import { TextField } from '../../components/TextField';
import { useCountdown } from '../../hooks/useCountdown';
import { strings } from '../../i18n/it';
import { useThemeColors } from '../../theme/colors';

export default function RegisterScreen() {
  const colors = useThemeColors();
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [consent, setConsent] = useState(false);
  const [province, setProvince] = useState<string | null>(null); // ISTAT code
  // Errors found on the device before calling the API; cleared on every new attempt.
  const [clientErrors, setClientErrors] = useState<{ consent?: string; confirmation?: string; province?: string }>({});
  const { mutate, isPending, error, reset } = useRegister();
  const countdown = useCountdown();

  // `error` is `Error | null`; `instanceof` narrows it so the ApiError getters can be used.
  const apiError = error instanceof ApiError ? error : null;
  // Laravel 422 shape: `errors: { field: [messages] }`. Show the first message of each field next to that field.
  const serverError = (field: string): string | null => apiError?.errors[field]?.[0] ?? null;

  // AC-3: the backend flags a taken email; show our own text and offer Sign in / Forgot password.
  const emailTaken = apiError?.emailTaken === true;
  const emailError = emailTaken ? strings.register.emailTaken : serverError('email');
  const networkMessage = formErrorMessage(error);
  const throttleMessage =
    apiError?.status === 429 && countdown.isRunning ? strings.throttle.tryAgainIn(countdown.secondsLeft) : null;
  const start = countdown.start;

  // A 429 starts the wait. The effect runs once per new error object.
  useEffect(() => {
    if (apiError?.status === 429) {
      start(apiError.retryAfter ?? 60);
    }
  }, [apiError, start]);

  function submit() {
    if (isPending || countdown.isRunning) {
      return;
    }
    reset();
    const errors: { consent?: string; confirmation?: string; province?: string } = {};
    if (!consent) {
      errors.consent = strings.consent.required;
    }
    if (password !== confirmation) {
      errors.confirmation = strings.fields.passwordMismatch;
    }
    if (!province) {
      errors.province = strings.province.required;
    }
    setClientErrors(errors);
    // `province` is re-checked here so TypeScript narrows it from `string | null` to `string` below.
    if (errors.consent || errors.confirmation || errors.province || !province) {
      return;
    }
    mutate({
      name,
      email: email.trim(),
      password,
      password_confirmation: confirmation,
      terms_accepted: consent,
      province,
    });
  }

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.flex}>
      <Stack.Screen options={{ title: strings.register.title, headerShown: true }} />
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <TextField
          label={strings.fields.name}
          value={name}
          onChangeText={setName}
          error={serverError('name')}
          autoComplete="name"
          textContentType="name"
        />
        <TextField
          label={strings.fields.email}
          value={email}
          onChangeText={setEmail}
          error={emailError}
          keyboardType="email-address"
          autoCapitalize="none"
          autoCorrect={false}
          autoComplete="email"
          textContentType="emailAddress"
        />
        {emailTaken ? (
          <>
            <Link href="/login" style={[styles.link, { color: colors.link }]}>
              <Text>{strings.register.signIn}</Text>
            </Link>
            <Link href="/forgot-password" style={[styles.link, { color: colors.link }]}>
              <Text>{strings.login.forgotPassword}</Text>
            </Link>
          </>
        ) : null}
        <PasswordField
          purpose="new"
          label={strings.fields.password}
          value={password}
          onChangeText={setPassword}
          error={serverError('password')}
        />
        <PasswordRulesHint />
        <PasswordField
          purpose="new"
          label={strings.fields.confirmPassword}
          value={confirmation}
          onChangeText={setConfirmation}
          error={clientErrors.confirmation ?? serverError('password_confirmation')}
        />
        <ProvincePicker
          value={province}
          onChange={setProvince}
          error={clientErrors.province ?? serverError('province')}
        />
        <ConsentCheckbox
          checked={consent}
          onChange={setConsent}
          error={clientErrors.consent ?? serverError('terms_accepted')}
        />
        <FormMessage message={networkMessage} type="error" />
        <FormMessage message={throttleMessage} type="error" />
        <SubmitButton
          title={strings.register.submit}
          onPress={submit}
          loading={isPending}
          disabled={countdown.isRunning}
        />
        <Link href="/login" style={[styles.link, { color: colors.link }]}>
          <Text>{strings.register.haveAccount}</Text>
        </Link>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  content: { gap: 16, padding: 20 },
  link: {
    fontSize: 16,
    minHeight: 44,
    paddingVertical: 10,
    textAlign: 'center',
  },
});
