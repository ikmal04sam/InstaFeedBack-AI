import { Activity } from 'lucide-react';
import { panel } from './essay-types';

export type Snapshot = {
    local: string;
    public: string;
    database: string;
    worker: string;
    tunnel: { state: string; connections: number | null };
    cpu: number | null;
    ram: number | null;
    disk: number | null;
    checked: string;
};

function Usage({ label, value }: { label: string; value: number | null }) {
    return (
        <div>
            <div className="mb-1.5 flex justify-between gap-2 text-sm">
                <span>{label}</span>
                <strong className="tabular-nums">{value === null ? 'Unavailable' : value.toFixed(1) + '%'}</strong>
            </div>
            {value !== null && (
                <div
                    className="bg-muted h-2 overflow-hidden rounded-full"
                    role="meter"
                    aria-label={label}
                    aria-valuenow={value}
                    aria-valuemin={0}
                    aria-valuemax={100}
                >
                    <div className={'h-full rounded-full ' + (value >= 85 ? 'bg-amber-500' : 'bg-blue-500')} style={{ width: value + '%' }} />
                </div>
            )}
        </div>
    );
}

export function ServerMonitor({ server, queue }: { server?: Snapshot; queue: Record<string, number> }) {
    const checks = server
        ? [
              ['Local website', server.local],
              ['Public HTTPS from this PC', server.public],
              [
                  'Cloudflare Tunnel' + (server.tunnel.connections === null ? '' : ' · ' + server.tunnel.connections + ' connections'),
                  server.tunnel.state,
              ],
              ['PostgreSQL', server.database],
              ['Queue worker process', server.worker],
          ]
        : [];
    return (
        <section className={panel} aria-labelledby="server-heading">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 id="server-heading" className="flex items-center gap-2 text-lg font-semibold">
                    <Activity size={20} aria-hidden /> Server health
                </h2>
                <p role="status" className="text-muted-foreground text-sm">
                    {server ? 'Checked at ' + server.checked + ' MYT' : 'Checking the server…'}
                </p>
            </div>
            <div className="mt-4 grid gap-6 lg:grid-cols-2">
                <div>
                    <dl className="divide-y">
                        {checks.map(([label, status]) => (
                            <div key={label} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                                <dt>{label}</dt>
                                <dd
                                    className={
                                        'rounded-full px-3 py-1 text-xs font-semibold first-letter:uppercase ' +
                                        (['online', 'connected', 'running'].includes(status)
                                            ? 'bg-emerald-100 text-emerald-900'
                                            : status === 'unknown'
                                              ? 'bg-muted'
                                              : 'bg-amber-100 text-amber-950')
                                    }
                                >
                                    {status}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    {server && server.public !== 'online' && (
                        <p className="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-950">
                            {server.public === 'certificate error'
                                ? 'This PC could not verify the certificate. Keep certificate checks enabled.'
                                : 'The public health check failed from this PC.'}{' '}
                            Check the site on a second network before concluding it is offline.
                        </p>
                    )}
                </div>
                <div className="space-y-4">
                    {server && (
                        <>
                            <Usage label="CPU usage" value={server.cpu} />
                            <Usage label="RAM usage" value={server.ram} />
                            <Usage label="Application drive used" value={server.disk} />
                            {server.disk !== null && server.disk >= 85 && (
                                <p className="text-sm font-medium text-amber-800 dark:text-amber-300">
                                    The drive is at least 85% full. Check available space for backups and logs.
                                </p>
                            )}
                        </>
                    )}
                    <h3 className="font-semibold">Current assessment queue</h3>
                    <dl className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        {['waiting', 'running', 'interrupted', 'failed'].map((key) => (
                            <div key={key} className="bg-muted/60 rounded-lg px-2 py-3 text-center">
                                <dt className="text-xs capitalize">{key}</dt>
                                <dd className="mt-1 text-xl font-semibold tabular-nums">{queue[key] ?? 0}</dd>
                            </div>
                        ))}
                    </dl>
                    {queue.interrupted > 0 && (
                        <p className="text-muted-foreground text-sm">Interrupted reviews have had no progress for over 10 minutes.</p>
                    )}
                    {server?.worker === 'stopped' && (
                        <p className="text-sm font-medium">Run the manual startup script on the hosting PC to restart the worker.</p>
                    )}
                </div>
            </div>
        </section>
    );
}
