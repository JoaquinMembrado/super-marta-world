<?php
declare(strict_types=1);

namespace SMW\Controllers;

use SMW\Core\Request;
use SMW\Core\Response;

final class PlaceholderController
{
    /**
     * @param array<string, string> $params
     */
    public function apiNotReady(Request $request, array $params = []): Response
    {
        return Response::json([
            'success' => false,
            'data' => null,
            'error' => [
                'code' => 'PHASE_NOT_IMPLEMENTED',
                'message' => 'La API v1 está reservada en la arquitectura y se implementará en fases posteriores.',
            ],
        ], 501);
    }

    /**
     * @param array<string, string> $params
     */
    public function adminNotReady(Request $request, array $params = []): Response
    {
        return Response::html(
            '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Merengue — Fase 9</title></head><body><h1>Panel /merengue</h1><p>Estructura reservada. El panel administrativo se implementará en la Fase 9.</p></body></html>',
            501
        );
    }
}
