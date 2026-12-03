<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class IsExecutive
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user()->employee) {
            return response()->json([
                'status' => '403',
                'error' => 'Forbidden',
                'message' => 'You do not have permission to access this resource.'
            ], 403);
        }
        
        $position = strtolower($request->user()->employee->position->name);
        $executivePositions = ['cco', 'ceo', 'cmo', 'cfo', 'coo', 'hr'];
        
        if (!in_array($position, $executivePositions)) {
            return response()->json([
                'status' => '403',
                'error' => 'Forbidden',
                'message' => 'You do not have permission to access this resource.'
            ], 403);
        }

        return $next($request);
    }
}