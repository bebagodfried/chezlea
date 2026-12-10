/**
 * Lightweight performance marks used by the reproducible harness in
 * `scripts/perf-harness.sh`. Marks are only emitted in development builds so
 * they never pollute a production log. `performance.now()` is relative to the
 * JS runtime boot, which makes device numbers comparable across runs on the
 * same tablet/build.
 */
const clock = (
  globalThis as { performance?: { now?: () => number } }
).performance;

function readClock(): number {
  return clock?.now ? clock.now() : Date.now();
}

const origin = readClock();

export function perfNow(): number {
  return readClock() - origin;
}

export function markPerf(
  name: string,
  detail?: Record<string, string | number | boolean>,
): void {
  if (!__DEV__) return;
  const suffix = detail
    ? ` ${Object.entries(detail)
        .map(([key, value]) => `${key}=${value}`)
        .join(' ')}`
    : '';
  // eslint-disable-next-line no-console
  console.info(`[perf] ${name} ${perfNow().toFixed(1)}ms${suffix}`);
}
