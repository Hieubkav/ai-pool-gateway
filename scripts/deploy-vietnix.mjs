import { appendFileSync, mkdirSync, readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const ROOT_DIR = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const LOG_FILE = resolve(ROOT_DIR, 'storage/logs/deploy-hook.log');
const SSH_HOST = process.env.DEPLOY_SSH_HOST || 'vietnix-host69';
const REMOTE_DIR = process.env.DEPLOY_REMOTE_DIR || '~/free-api.vitrasau.info.vn';
const TARGET_BRANCH = process.env.DEPLOY_BRANCH || 'master';
const ZERO_SHA = '0000000000000000000000000000000000000000';
const REMOTE_CMD = `cd ${REMOTE_DIR} && git pull origin ${TARGET_BRANCH} && php artisan migrate --force && php artisan config:clear && php artisan route:clear && php artisan view:clear`;

function logLine(message) {
    mkdirSync(dirname(LOG_FILE), { recursive: true });
    appendFileSync(LOG_FILE, `[${new Date().toISOString()}] ${message}\n`, 'utf8');
}

function runSshDeploy({ inherit = false } = {}) {
    const args = [
        '-o', 'BatchMode=yes',
        '-o', 'ConnectTimeout=12',
        '-o', 'StrictHostKeyChecking=accept-new',
        SSH_HOST,
        REMOTE_CMD,
    ];

    return spawnSync('ssh', args, {
        cwd: ROOT_DIR,
        stdio: inherit ? 'inherit' : 'pipe',
        encoding: 'utf8',
        windowsHide: !inherit,
    });
}

function readPrePushMasterSha() {
    let raw = '';
    try {
        raw = readFileSync(0, 'utf8');
    } catch {
        return null;
    }

    const expectedRef = `refs/heads/${TARGET_BRANCH}`;
    for (const line of raw.split(/\r?\n/)) {
        const trimmed = line.trim();
        if (!trimmed) {
            continue;
        }
        const [localRef, localSha, remoteRef] = trimmed.split(/\s+/);
        if (remoteRef === expectedRef && localRef !== '(delete)' && localSha && localSha !== ZERO_SHA) {
            return localSha;
        }
    }

    return null;
}

function getRemoteHeadSha(remoteName) {
    const res = spawnSync('git', ['ls-remote', remoteName, `refs/heads/${TARGET_BRANCH}`], {
        cwd: ROOT_DIR,
        encoding: 'utf8',
        windowsHide: true,
    });
    if (res.status !== 0 || !res.stdout) {
        return null;
    }
    const first = res.stdout.trim().split(/\s+/)[0];
    return first || null;
}

function sleep(ms) {
    return new Promise((resolvePromise) => setTimeout(resolvePromise, ms));
}

async function watchAndDeploy(expectedSha, remoteName) {
    logLine(`START watch-and-deploy remote=${remoteName} branch=${TARGET_BRANCH} expectedSha=${expectedSha}`);
    await sleep(500);

    let matched = false;
    for (let attempt = 1; attempt <= 60; attempt++) {
        const remoteSha = getRemoteHeadSha(remoteName);
        if (remoteSha === expectedSha) {
            matched = true;
            logLine(`REMOTE synced on attempt #${attempt} (${remoteSha}), running SSH deploy...`);
            break;
        }
        await sleep(1000);
    }

    if (!matched) {
        logLine(`ABORT remote ${remoteName}/${TARGET_BRANCH} did not reach ${expectedSha} within 60s.`);
        process.exit(1);
    }

    const res = runSshDeploy({ inherit: false });
    if (res.stdout?.trim()) {
        logLine(`SSH STDOUT:\n${res.stdout.trim()}`);
    }
    if (res.stderr?.trim()) {
        logLine(`SSH STDERR:\n${res.stderr.trim()}`);
    }

    if (res.status === 0) {
        logLine(`SUCCESS deployed ${expectedSha} to ${SSH_HOST}`);
        process.exit(0);
    }

    logLine(`FAILED ssh exit=${res.status ?? 'null'} error=${res.error?.message ?? 'unknown'}`);
    process.exit(res.status ?? 1);
}

const args = process.argv.slice(2);
const mode = args[0] || '--now';

if (mode === '--now') {
    console.log(`[vietnix-deploy] Running on ${SSH_HOST}: ${REMOTE_CMD}`);
    const res = runSshDeploy({ inherit: true });
    process.exit(res.status ?? 1);
}

if (mode === '--from-pre-push') {
    if (process.env.SKIP_VIETNIX_DEPLOY === '1') {
        process.exit(0);
    }

    const remoteName = args[1] || 'origin';
    const localSha = readPrePushMasterSha();
    if (!localSha) {
        process.exit(0);
    }

    const child = spawn(
        process.execPath,
        [fileURLToPath(import.meta.url), '--watch-and-deploy', localSha, remoteName],
        {
            cwd: ROOT_DIR,
            detached: true,
            stdio: 'ignore',
            windowsHide: true,
        }
    );
    child.unref();

    console.error(`[vietnix-deploy] Sau khi push ${TARGET_BRANCH} (${localSha.slice(0, 7)}) xong, he thong se tu dong SSH vao ${SSH_HOST} keo code. Xem log: storage/logs/deploy-hook.log`);
    process.exit(0);
}

if (mode === '--watch-and-deploy') {
    const [, expectedSha, remoteName = 'origin'] = args;
    if (!expectedSha) {
        process.exit(1);
    }
    await watchAndDeploy(expectedSha, remoteName);
}
