<?php

namespace NomiMCP\HTTP\Middleware;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Deps\BitApps\WPKit\Http\Response;
use NomiMCP\Deps\BitApps\WPKit\Utils\Capabilities;

class AdminCheckerMiddleware
{
    public function handle($request, $next)
    {
        if (!Capabilities::check('manage_options')) {
            return Response::error('You do not have permission to perform this action.')->send();
        }

        return $next($request);
    }
}
