"""Summarise every run in docs/phase-25, including failed trials."""
import csv
import json
import math
from pathlib import Path
from statistics import mean, median

out = Path(__file__).resolve().parents[2] / 'docs' / 'phase-25'
runs = []
details = []
for file in sorted(out.glob('*.json')):
    data = json.loads(file.read_text(encoding='utf8'))
    samples = data['samples_unix_cpu_ram']
    responses = data['submissions']
    original = data['worker']
    final = data['retry'] or original
    rows = []
    for request in responses:
        start, end = request['start'], request['end']
        position, result = next((i, j) for i, j in enumerate(original['jobs'], 1) if j['run'] == request['run'])
        done = next(j for j in final['jobs'] if j['run'] == request['run'])
        rows.append(dict(trial=file.stem, mode=data['mode'], requests=data['n'], writer=request['writer'],
                         queue_position=position, submit_ms=round(1000*(end-start), 2),
                         wait_s=round(result['start']-end, 4), first_service_s=round(result['end']-result['start'], 4),
                         turnaround_s=round(done['end']-start, 4), initial=result['state'],
                         final=done['state'], ownership_ok=done['owned']))
    details.extend(rows)
    cpu = [s[1] for s in samples]
    ram = [s[2] for s in samples]
    runs.append(dict(trial=file.stem, mode=data['mode'], requests=data['n'], passed=data['passed'],
                     saved=final['saved'], remaining=final['remaining'], samples=len(cpu),
                     cpu_mean_pct=round(mean(cpu), 2) if cpu else None, cpu_max_pct=max(cpu, default=None),
                     ram_max_pct=max(ram, default=None), submit_median_ms=round(median(r['submit_ms'] for r in rows), 2),
                     duration_s=round(max(j['end'] for j in final['jobs'])-min(a['start'] for a in responses), 4)))

for name, rows in [('trials', runs), ('submissions', details)]:
    with (out/(name+'.csv')).open('w', encoding='utf8', newline='') as f:
        writer = csv.DictWriter(f, fieldnames=list(rows[0]))
        writer.writeheader()
        writer.writerows(rows)

for n in (1, 2, 5, 10):
    rows = [r for r in details if r['mode'] == 'fixture' and r['requests'] == n]
    if rows:
        times = sorted(r['submit_ms'] for r in rows)
        print(n, 'writers', len(times), 'requests median', median(times), 'nearest rank p95', times[math.ceil(.95*len(times))-1])

template = Path(__file__).with_name('report.html').read_text(encoding='utf-8-sig')
payload = json.dumps(dict(runs=runs, rows=details)).replace('<', r'\u003c')
(out / 'report.html').write_text(template.replace('__DATA__', payload), encoding='utf8')
