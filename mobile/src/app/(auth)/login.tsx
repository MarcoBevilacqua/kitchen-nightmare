import { Link, Stack } from "expo-router";
import { useEffect, useState } from "react";
import {
    KeyboardAvoidingView,
    Platform,
    ScrollView,
    StyleSheet,
    Text,
} from "react-native";

import { ApiError } from "../../api/client";
import { formErrorMessage } from "../../api/errors";
import { useLogin } from "../../auth/hooks";
import { useSession } from "../../auth/SessionProvider";
import { FormMessage } from "../../components/FormMessage";
import { PasswordField } from "../../components/PasswordField";
import { SubmitButton } from "../../components/SubmitButton";
import { TextField } from "../../components/TextField";
import { useCountdown } from "../../hooks/useCountdown";
import { strings } from "../../i18n/it";
import { useThemeColors } from "../../theme/colors";

export default function LoginScreen() {
    const colors = useThemeColors();
    const [email, setEmail] = useState("");
    const [password, setPassword] = useState("");
    const { notice } = useSession();
    const { mutate, isPending, error, reset } = useLogin();
    const countdown = useCountdown();

    // `error` is `Error | null`; `instanceof` narrows it so the ApiError getters can be used.
    const apiError = error instanceof ApiError ? error : null;
    const start = countdown.start;

    // A 429 starts the wait. The effect runs once per new error object.
    useEffect(() => {
        if (apiError?.status === 429) {
            start(apiError.retryAfter ?? 60);
        }
    }, [apiError, start]);

    const noticeText =
        notice === "session-ended"
            ? strings.notices.sessionEnded
            : notice === "account-deleted"
              ? strings.notices.accountDeleted
              : null;

    // Wrong credentials: always the same generic text, whatever the server says (no hint about which part is wrong).
    const emailError = apiError?.isValidationError
        ? strings.login.invalidCredentials
        : null;
    const networkMessage = formErrorMessage(error);
    const throttleMessage =
        apiError?.status === 429 && countdown.isRunning
            ? strings.throttle.tryAgainIn(countdown.secondsLeft)
            : null;

    function submit() {
        if (isPending || countdown.isRunning) {
            return;
        }
        reset();
        mutate({ email: email.trim(), password });
    }

    return (
        <KeyboardAvoidingView
            behavior={Platform.OS === "ios" ? "padding" : undefined}
            style={styles.flex}
        >
            <Stack.Screen
                options={{ title: strings.login.title, headerShown: true }}
            />
            <ScrollView
                contentContainerStyle={styles.content}
                keyboardShouldPersistTaps="handled"
            >
                <FormMessage message={noticeText} type="info" />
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
                <PasswordField
                    purpose="current"
                    label={strings.fields.password}
                    value={password}
                    onChangeText={setPassword}
                />
                <FormMessage message={networkMessage} type="error" />
                <FormMessage message={throttleMessage} type="error" />
                <SubmitButton
                    title={strings.login.submit}
                    onPress={submit}
                    loading={isPending}
                    disabled={countdown.isRunning}
                />
                <Link href="/register" style={[styles.link, { color: colors.link }]}>
                    <Text>{strings.login.createAccount}</Text>
                </Link>
                <Link href="/forgot-password" style={[styles.link, { color: colors.link }]}>
                    <Text>{strings.login.forgotPassword}</Text>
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
        textAlign: "center",
    },
});
