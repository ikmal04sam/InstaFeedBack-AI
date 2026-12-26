"""Bounded synthetic submission benchmark. Run from the repository root on Windows."""
import argparse
import ctypes as c
import datetime
import json
import os
import pathlib
import secrets
import subprocess as sp
import threading
import time

root = pathlib.Path(__file__).resolve().parents[2]
out = root / 'docs' / 'phase-25'
out.mkdir(exist_ok=True)
kernel = c.windll.kernel32


def counters():
    idle, system, user = c.c_ulonglong(), c.c_ulonglong(), c.c_ulonglong()
    if not kernel.GetSystemTimes(c.byref(idle), c.byref(system), c.byref(user)):
        raise OSError('CPU counters unavailable')
    return idle.value, system.value + user.value


def monitor(stop, samples):
    idle, total = counters()
    while True:
        done = stop.wait(1)
        i, t = counters()
        mem = (c.c_ulonglong * 8)()
        mem[0] = c.sizeof(mem)
        if t > total and kernel.GlobalMemoryStatusEx(c.byref(mem)):
            samples.append([round(time.time(), 3), round(100*(1-(i-idle)/(t-total)), 2),
                            round(100*(1-mem[2]/mem[1]), 2)])
        idle, total = i, t
        if done:
            return


def run(n, mode):
    target = 'if_load_' + secrets.token_hex(12)

    def command(action, arg=0):
        return ['php', 'tests/Load/worker.php', action, target, str(arg)]

    def call(action, arg=0):
        return sp.check_output(command(action, arg), cwd=root, timeout=1050 if action == 'work' else 90)

    print(mode, n, 'starting', target, flush=True)
    call('create')
    writers, samples = [], []
    stop = threading.Event()
    sampler = threading.Thread(target=monitor, args=(stop, samples), daemon=True)
    try:
        call('setup', n)
        for i in range(1, n+1):
            action = command('duplicate', 1) if mode == 'duplicate' else command('submit', i)
            writers.append(sp.Popen(action, cwd=root, stdin=sp.PIPE, stdout=sp.PIPE))
        for p in writers:
            if p.stdout.readline().strip() != b'ready':
                raise RuntimeError('Writer failed to initialize')
        sampler.start()
        for p in writers:
            p.stdin.write(b'go\n')
            p.stdin.flush()
        accepted = []
        for p in writers:
            raw = p.communicate(timeout=60)[0]
            if p.returncode:
                raise RuntimeError('Writer failed: '+str(p.returncode))
            accepted.append(json.loads(raw))
        print(len(accepted), 'accepted', flush=True)
        work = json.loads(call('work', 'fixture' if mode == 'duplicate' else mode))
        retry = None
        if mode == 'fault' and work['jobs'][0]['state'] == 'failed':
            call('retry')
            retry = json.loads(call('work', 'fixture'))
        stop.set()
        sampler.join()
        final = retry or work
        expected = 1 if mode == 'duplicate' else n
        passed = (len(work['jobs']) == expected and len(final['jobs']) == expected and final['remaining'] == 0
                  and final['saved'] == expected and all(j['owned'] for j in final['jobs'])
                  and {a['run'] for a in accepted} == {j['run'] for j in final['jobs']}
                  and (mode != 'fault' or (retry is not None and work['saved'] == 0)))
        data = dict(mode=mode, n=n, passed=passed, submissions=accepted, worker=work,
                    retry=retry, samples_unix_cpu_ram=samples)
        file = out / (datetime.datetime.now().strftime('%Y%m%d-%H%M%S')+f'-{mode}-{n}.json')
        file.write_text(json.dumps(data, indent=2), encoding='utf8')
        print(file.name, 'PASS' if passed else 'FAIL', flush=True)
        if not passed:
            raise RuntimeError('Review integrity check failed')
    finally:
        stop.set()
        for p in writers:
            if p.poll() is None:
                p.kill()
                p.wait()
        call('drop')


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('mode', choices=['real', 'fixture', 'fault', 'duplicate'])
    parser.add_argument('n', type=int, choices=[1, 2, 5, 10])
    parser.add_argument('--short-context', action='store_true', help='Run the Phase 26 adaptive context benchmark')
    args = parser.parse_args()
    os.environ['OLLAMA_SHORT_CONTEXT'] = 'true' if args.short_context else 'false'
    if args.short_context:
        out = root / 'docs' / 'phase-26'
        out.mkdir(exist_ok=True)
    if (args.mode == 'real' and args.n > 2) or (args.mode == 'fault' and args.n != 1):
        parser.error('Use at most two real submissions or one injected failure.')
    run(args.n, args.mode)
