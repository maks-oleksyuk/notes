import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

interface FakeScript {
  src: string;
  onload: () => void;
  onerror: () => void;
  remove: () => void;
}

const scripts: FakeScript[] = [];
const removeScript = vi.fn();
const execute =
  vi.fn<(key: string, options: { action: string }) => Promise<string>>();

/** The site key is read when the module is loaded, and the script is cached in it. */
function loadClient(siteKey = 'site-key') {
  vi.stubEnv('NEXT_PUBLIC_RECAPTCHA_SITE_KEY', siteKey);
  return import('../client');
}

beforeEach(() => {
  vi.resetModules();
  scripts.length = 0;
  removeScript.mockReset();
  execute.mockReset().mockResolvedValue('token');
  vi.stubGlobal('document', {
    createElement: () => ({ remove: removeScript }),
    head: {
      append: (script: FakeScript) => {
        scripts.push(script);
      },
    },
  });
  vi.stubGlobal('window', {
    grecaptcha: { ready: (callback: () => void) => callback(), execute },
  });
});

afterEach(() => {
  vi.unstubAllEnvs();
  vi.unstubAllGlobals();
});

describe('getRecaptchaToken', () => {
  it('waits for the script, then asks for a token of the given action', async () => {
    const { getRecaptchaToken } = await loadClient();

    const token = getRecaptchaToken('login');
    expect(scripts[0].src).toBe(
      'https://www.google.com/recaptcha/api.js?render=site-key',
    );
    expect(execute).not.toHaveBeenCalled();
    scripts[0].onload();

    await expect(token).resolves.toBe('token');
    expect(execute).toHaveBeenCalledWith('site-key', { action: 'login' });
  });

  it('loads the script once, but asks for a fresh token every time', async () => {
    const { getRecaptchaToken, preloadRecaptcha } = await loadClient();

    preloadRecaptcha();
    scripts[0].onload();
    await getRecaptchaToken('login');
    await getRecaptchaToken('login');

    expect(scripts).toHaveLength(1);
    expect(execute).toHaveBeenCalledTimes(2);
  });

  it('rejects when the script fails to load, and the next call loads it again', async () => {
    const { getRecaptchaToken } = await loadClient();

    const failed = getRecaptchaToken('login');
    scripts[0].onerror();
    await expect(failed).rejects.toThrow('reCAPTCHA failed to load');
    expect(removeScript).toHaveBeenCalledTimes(1);

    const retried = getRecaptchaToken('login');
    scripts[1].onload();
    await expect(retried).resolves.toBe('token');
  });
});

describe('preloadRecaptcha', () => {
  it('a failed preload is silent and the submit loads the script again', async () => {
    const { getRecaptchaToken, preloadRecaptcha } = await loadClient();

    // An unhandled rejection here would fail the test run.
    preloadRecaptcha();
    scripts[0].onerror();
    const token = getRecaptchaToken('login');
    scripts[1].onload();

    await expect(token).resolves.toBe('token');
  });
});

it('does nothing without a site key', async () => {
  const { getRecaptchaToken, preloadRecaptcha } = await loadClient('');

  preloadRecaptcha();

  await expect(getRecaptchaToken('login')).resolves.toBeUndefined();
  expect(scripts).toHaveLength(0);
});
