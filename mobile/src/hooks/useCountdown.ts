import { useCallback, useEffect, useState } from 'react';

/**
 * Counts down from a number of seconds to 0 (resend-code timer, AC-22).
 * Returns `{ secondsLeft, isRunning, start(seconds) }`; `start` also restarts a running countdown.
 */
export function useCountdown(initialSeconds = 0) {
  const [secondsLeft, setSecondsLeft] = useState(initialSeconds);
  const isRunning = secondsLeft > 0;

  // `start` only changes the number; the effect below owns the timer.
  const start = useCallback((seconds: number) => setSecondsLeft(Math.max(0, Math.floor(seconds))), []);

  useEffect(() => {
    if (!isRunning) {
      return;
    }
    const interval = setInterval(() => {
      // Functional update: always based on the latest value, never a stale closure.
      setSecondsLeft((current) => Math.max(0, current - 1));
    }, 1000);
    // Cleanup runs on unmount and when `isRunning` flips, so no timer is ever leaked.
    return () => clearInterval(interval);
  }, [isRunning]);

  return { secondsLeft, isRunning, start };
}
