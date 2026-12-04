<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** The MCP endpoint signs a user in by the personal token made on the "MCP bağlantısı" page (only its hash is stored). */
class McpToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->bearerToken();
        $user = $token === '' ? null : User::where('mcp_token', hash('sha256', $token))->where('is_active', true)->first();
        if ($user === null) {
            return response()->json(['error' => 'Geçersiz veya eksik MCP anahtarı.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }
        if ($user->mcp_token_used_at === null || $user->mcp_token_used_at->lt(now()->subMinutes(10))) {
            $user->forceFill(['mcp_token_used_at' => now()])->saveQuietly();
        }
        Auth::setUser($user);

        return $next($request);
    }
}
