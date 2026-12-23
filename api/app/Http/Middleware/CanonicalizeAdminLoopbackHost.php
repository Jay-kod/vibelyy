<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CanonicalizeAdminLoopbackHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('admin', 'admin/*')) {
            return $next($request);
        }

        $host = strtolower(trim($request->getHost(), '[]'));
        if (! in_array($host, ['127.0.0.1', '::1'], true)) {
            return $next($request);
        }

        $port = $request->getPort();
        $defaultPort = $request->isSecure() ? 443 : 80;
        $portSuffix = $port === $defaultPort ? '' : ':'.$port;
        $canonicalUrl = $request->getScheme().'://localhost'.$portSuffix;
        $target = $request->isMethod('GET') || $request->isMethod('HEAD')
            ? $canonicalUrl.$request->getRequestUri()
            : $canonicalUrl.'/admin/login';

        return redirect()->to($target);
    }
}
