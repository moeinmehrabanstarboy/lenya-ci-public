import { mkdir, open, unlink } from 'node:fs/promises';
import path from 'node:path';

const baseUrlValue = process.env.AI_LOAD_TEST_BASE_URL;
const sessionsFile = process.env.AI_LOAD_TEST_SESSIONS_FILE;
const secret = process.env.AI_LOAD_TEST_PASSWORD;
const allowedHostValue = process.env.AI_LOAD_TEST_ALLOWED_HOST;
const targetVus = Number(
    process.env.AI_LOAD_TEST_TARGET_VUS ??
        process.env.AI_LOAD_TEST_USER_COUNT ??
        1000,
);
const loginConcurrency = Number(
    process.env.AI_LOAD_TEST_LOGIN_CONCURRENCY ?? 10,
);
const emailPrefix = process.env.AI_LOAD_TEST_EMAIL_PREFIX ?? 'lenya-ai-load-';
const emailDomain = 'example.test';

function configuration() {
    if (!baseUrlValue || !sessionsFile || !secret) {
        throw new Error(
            'Set AI_LOAD_TEST_BASE_URL, AI_LOAD_TEST_SESSIONS_FILE, and AI_LOAD_TEST_PASSWORD.',
        );
    }

    const baseUrl = new URL(baseUrlValue);
    const localHosts = new Set(['localhost', '127.0.0.1', '::1']);
    const local = localHosts.has(baseUrl.hostname);

    if (baseUrl.protocol !== 'https:' && !local) {
        throw new Error('Remote AI load-test targets must use HTTPS.');
    }

    if (
        !local &&
        (process.env.AI_LOAD_TEST_TARGET_ENV !== 'staging' ||
            process.env.AI_LOAD_TEST_ALLOW_REMOTE !== 'true' ||
            /(^|[.-])(prod|production)([.-]|$)/i.test(baseUrl.hostname))
    ) {
        throw new Error(
            'Remote load testing requires an explicitly confirmed non-production staging target.',
        );
    }

    if (
        !local &&
        (!allowedHostValue ||
            baseUrl.hostname.toLowerCase() !==
                allowedHostValue.trim().toLowerCase())
    ) {
        throw new Error(
            'Remote AI load-test host must exactly match AI_LOAD_TEST_ALLOWED_HOST.',
        );
    }

    if (!Number.isInteger(targetVus) || targetVus < 1 || targetVus > 1000) {
        throw new Error(
            'AI_LOAD_TEST_TARGET_VUS must be an integer from 1 to 1000.',
        );
    }

    if (
        !Number.isInteger(loginConcurrency) ||
        loginConcurrency < 1 ||
        loginConcurrency > 50
    ) {
        throw new Error(
            'AI_LOAD_TEST_LOGIN_CONCURRENCY must be an integer from 1 to 50.',
        );
    }

    if (secret.length < 24) {
        throw new Error(
            'AI_LOAD_TEST_PASSWORD must contain at least 24 characters.',
        );
    }

    return { baseUrl, local };
}

function absorbCookies(jar, response) {
    const values =
        typeof response.headers.getSetCookie === 'function'
            ? response.headers.getSetCookie()
            : [response.headers.get('set-cookie')].filter(Boolean);

    for (const value of values) {
        const pair = value.split(';', 1)[0];
        const separator = pair.indexOf('=');

        if (separator <= 0) {
            continue;
        }

        jar.set(pair.slice(0, separator), pair.slice(separator + 1));
    }
}

function cookieHeader(jar) {
    return [...jar.entries()]
        .map(([name, value]) => name + '=' + value)
        .join('; ');
}

function xsrfHeaderFrom(jar) {
    const token = jar.get('XSRF-TOKEN');

    if (!token) {
        throw new Error('Laravel did not issue an XSRF-TOKEN cookie.');
    }

    return decodeURIComponent(token);
}

async function request(url, init = {}) {
    return fetch(url, {
        ...init,
        redirect: 'manual',
        signal: AbortSignal.timeout(20000),
    });
}

async function createSession(baseUrl, index) {
    const suffix = String(index).padStart(4, '0');
    const email = emailPrefix + suffix + '@' + emailDomain;
    const password = secret + ':' + suffix;
    const jar = new Map();

    const loginPage = await request(new URL('/login', baseUrl));
    if (loginPage.status !== 200) {
        throw new Error('Login page returned HTTP ' + loginPage.status + '.');
    }
    absorbCookies(jar, loginPage);
    await loginPage.body?.cancel();

    const xsrfHeaderToken = xsrfHeaderFrom(jar);
    const login = await request(new URL('/login', baseUrl), {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfHeaderToken,
            Cookie: cookieHeader(jar),
        },
        body: JSON.stringify({ email, password }),
    });
    absorbCookies(jar, login);

    if (![200, 201, 204, 302, 303].includes(login.status)) {
        await login.body?.cancel();
        throw new Error(
            'Login failed for load-test identity ' +
                suffix +
                ' (HTTP ' +
                login.status +
                ').',
        );
    }

    const redirect = login.headers.get('location');
    if (redirect && new URL(redirect, baseUrl).pathname === '/login') {
        await login.body?.cancel();
        throw new Error(
            'Login redirected back to the login page for identity ' +
                suffix +
                '.',
        );
    }
    await login.body?.cancel();

    const sessionCookieName =
        process.env.AI_LOAD_TEST_SESSION_COOKIE_NAME ?? 'laravel_session';

    if (!jar.has(sessionCookieName)) {
        throw new Error(
            'Laravel did not issue the configured session cookie for identity ' +
                suffix +
                '.',
        );
    }

    const bootstrap = await request(new URL('/api/ai/v1/bootstrap', baseUrl), {
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            Cookie: cookieHeader(jar),
        },
    });
    absorbCookies(jar, bootstrap);
    await bootstrap.body?.cancel();

    if (bootstrap.status !== 200) {
        throw new Error(
            'Authenticated AI bootstrap failed for identity ' +
                suffix +
                ' (HTTP ' +
                bootstrap.status +
                ').',
        );
    }

    if (!jar.has(sessionCookieName)) {
        throw new Error(
            'Laravel did not retain the configured session cookie for identity ' +
                suffix +
                '.',
        );
    }

    const csrfToken = xsrfHeaderFrom(jar);

    return {
        cookie: cookieHeader(jar),
        csrfToken,
    };
}

async function main() {
    const { baseUrl, local } = configuration();
    const sessions = Array.from({ length: targetVus });
    let next = 0;
    let completed = 0;
    let failed = false;

    const workers = Array.from(
        { length: Math.min(loginConcurrency, targetVus) },
        async () => {
            while (!failed) {
                const index = next++;
                if (index >= targetVus) {
                    return;
                }

                sessions[index] = await createSession(baseUrl, index + 1);
                completed++;

                if (completed % 100 === 0 || completed === targetVus) {
                    process.stdout.write(
                        'Authenticated load-test sessions: ' +
                            completed +
                            '/' +
                            targetVus +
                            '\n',
                    );
                }
            }
        },
    );

    try {
        await Promise.all(workers);
    } catch (error) {
        failed = true;
        await Promise.allSettled(workers);
        throw error;
    }

    const uniqueCookies = new Set(sessions.map((session) => session.cookie));
    if (uniqueCookies.size !== targetVus) {
        throw new Error(
            'The target did not issue a distinct session for every load-test identity.',
        );
    }

    await mkdir(path.dirname(sessionsFile), { recursive: true });
    const output = await open(sessionsFile, 'wx', 0o600);

    try {
        await output.writeFile(JSON.stringify(sessions), { encoding: 'utf8' });
    } catch (error) {
        await output.close();
        await unlink(sessionsFile).catch(() => undefined);
        throw error;
    }

    await output.close();
    process.stdout.write(
        'Created ' +
            sessions.length +
            ' independently authenticated sessions for ' +
            (local ? 'a local' : 'the confirmed staging') +
            ' target. Credentials and cookie values were not printed.\n',
    );
    process.stdout.write('Session file: ' + sessionsFile + '\n');
}

main().catch((error) => {
    process.stderr.write(
        'AI load-test session preparation failed: ' + error.message + '\n',
    );
    process.exitCode = 1;
});
