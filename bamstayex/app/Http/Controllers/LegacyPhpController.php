<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LegacyPhpController extends Controller
{
    public function dispatch(Request $request, string $legacyScript): Response
    {
        $allowedScripts = array_unique(array_values(config('legacy.routes', [])));
        if (!in_array($legacyScript, $allowedScripts, true)) {
            abort(404);
        }

        $script = base_path($legacyScript);
        if (!is_file($script)) {
            abort(404);
        }

        $_SERVER['REQUEST_METHOD'] = $request->getMethod();
        $_SERVER['REQUEST_URI'] = $request->getRequestUri();
        $_SERVER['SCRIPT_NAME'] = $request->getBasePath() . $request->getPathInfo();
        $_GET = $request->query->all();
        $_POST = $request->request->all();
        $_COOKIE = $request->cookies->all();

        $bufferLevel = ob_get_level();
        ob_start();
        try {
            require $script;
        } catch (\Throwable $exception) {
            while (ob_get_level() > $bufferLevel) {
                ob_end_clean();
            }
            throw $exception;
        }

        $content = ob_get_clean();
        if (!is_string($content)) {
            throw new \RuntimeException('The legacy response could not be collected.');
        }

        return response($content);
    }
}