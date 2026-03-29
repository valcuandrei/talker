<?php

namespace App\Http\Controllers\Enrollment;

use App\Http\Controllers\Controller;
use App\Services\Voice\VoiceEnrollmentService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ShowEnrollmentIndexController extends Controller
{
    public function __invoke(Request $request, VoiceEnrollmentService $voiceEnrollmentService): Response
    {
        return Inertia::render('Enrollment/Index', [
            'voiceEnrollment' => $voiceEnrollmentService->status($request->user()),
        ]);
    }
}
