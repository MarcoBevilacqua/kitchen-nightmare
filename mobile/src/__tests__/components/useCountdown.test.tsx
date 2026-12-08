/** Spec 000, T18 (AC-22 resend countdown: "show how long to wait"). */
import { act, renderHook } from '@testing-library/react-native';

import { useCountdown } from '../../hooks/useCountdown';

beforeEach(() => jest.useFakeTimers());
afterEach(() => jest.useRealTimers());

describe('useCountdown', () => {
  it('AC-22 starts idle at 0 seconds', async () => {
    const { result } = await renderHook(() => useCountdown());
    expect(result.current.secondsLeft).toBe(0);
    expect(result.current.isRunning).toBe(false);
  });

  it('AC-22 start(n) counts down one second at a time to 0 and stops', async () => {
    const { result } = await renderHook(() => useCountdown());
    await act(async () => result.current.start(3));
    expect(result.current.secondsLeft).toBe(3);
    expect(result.current.isRunning).toBe(true);

    await act(async () => jest.advanceTimersByTime(1000));
    expect(result.current.secondsLeft).toBe(2);
    await act(async () => jest.advanceTimersByTime(1000));
    expect(result.current.secondsLeft).toBe(1);
    await act(async () => jest.advanceTimersByTime(1000));
    expect(result.current.secondsLeft).toBe(0);
    expect(result.current.isRunning).toBe(false);

    await act(async () => jest.advanceTimersByTime(5000));
    expect(result.current.secondsLeft).toBe(0);
  });

  it('AC-22 can be restarted with a new value while running', async () => {
    const { result } = await renderHook(() => useCountdown());
    await act(async () => result.current.start(60));
    await act(async () => jest.advanceTimersByTime(10_000));
    expect(result.current.secondsLeft).toBe(50);

    await act(async () => result.current.start(30));
    expect(result.current.secondsLeft).toBe(30);
    await act(async () => jest.advanceTimersByTime(1000));
    expect(result.current.secondsLeft).toBe(29);
  });

  it('AC-22 can be restarted after it reached 0', async () => {
    const { result } = await renderHook(() => useCountdown());
    await act(async () => result.current.start(1));
    await act(async () => jest.advanceTimersByTime(1000));
    expect(result.current.secondsLeft).toBe(0);

    await act(async () => result.current.start(2));
    expect(result.current.isRunning).toBe(true);
    await act(async () => jest.advanceTimersByTime(1000));
    expect(result.current.secondsLeft).toBe(1);
  });

  it('AC-22 accepts an initial value as the first argument', async () => {
    const { result } = await renderHook(() => useCountdown(5));
    expect(result.current.secondsLeft).toBe(5);
    await act(async () => jest.advanceTimersByTime(2000));
    expect(result.current.secondsLeft).toBe(3);
  });

  it('AC-22 stops ticking after unmount (no leaked timers)', async () => {
    // jest.getTimerCount() is not usable here: RNTL 14's async render/act schedule their own timers.
    // Instead, check that every interval the hook started has been cleared.
    const setIntervalSpy = jest.spyOn(globalThis, 'setInterval');
    const clearIntervalSpy = jest.spyOn(globalThis, 'clearInterval');
    const { result, unmount } = await renderHook(() => useCountdown());
    await act(async () => result.current.start(10));
    const started = setIntervalSpy.mock.results.map((call) => call.value);
    expect(started.length).toBeGreaterThan(0);

    await unmount();

    const cleared = clearIntervalSpy.mock.calls.map((call) => call[0]);
    for (const id of started) {
      expect(cleared).toContain(id);
    }
    setIntervalSpy.mockRestore();
    clearIntervalSpy.mockRestore();
  });
});
