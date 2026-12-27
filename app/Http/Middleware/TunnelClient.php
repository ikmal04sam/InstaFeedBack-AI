<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class TunnelClient
{
    public function handle(Request $request, Closure $next)
    {
        // The dedicated Apache origin accepts only the local cloudflared connector.
        $client = $request->header('CF-Connecting-IP');
        if (app()->isProduction() && $request->server('REMOTE_ADDR') === '127.0.0.1'
            && $request->getHost() === 'instafeedback.xyz' && $request->isSecure()
            && filter_var($client, FILTER_VALIDATE_IP)) {
            $request->server->set('REMOTE_ADDR', inet_ntop(inet_pton($client)));
        }

        return $next($request);
    }
}
