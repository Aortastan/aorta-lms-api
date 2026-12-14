<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Question;
use App\Models\QuestionReport;
use App\Services\RichTextSanitizer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Tymon\JWTAuth\Facades\JWTAuth;

class QuestionReportController extends Controller
{
    const PER_PAGE = 20;

    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status');

        $query = QuestionReport::with([
            'user:uuid,name,email',
            'question:uuid,title,question_type,type',
            'test:uuid,title',
            'replier:uuid,name',
        ])->orderByDesc('created_at');

        if (in_array($status, [QuestionReport::STATUS_PENDING, QuestionReport::STATUS_ANSWERED], true)) {
            $query->where('status', $status);
        }

        $reports = $query->paginate(self::PER_PAGE);

        return response()->json([
            'message' => 'Success get data',
            'pending_count' => QuestionReport::where('status', QuestionReport::STATUS_PENDING)->count(),
            'reports' => collect($reports->items())->map(function ($report) {
                return $this->present($report);
            })->values(),
            'pagination' => [
                'current_page' => $reports->currentPage(),
                'last_page' => $reports->lastPage(),
                'total' => $reports->total(),
            ],
        ], 200);
    }

    public function question($uuid): JsonResponse
    {
        $report = QuestionReport::find($uuid);
        if (!$report) {
            return response()->json(['message' => 'Data not found'], 404);
        }

        $question = Question::with('answers')->where('uuid', $report->question_uuid)->first();
        if (!$question) {
            return response()->json(['message' => 'Soal sudah tidak tersedia'], 404);
        }

        return response()->json([
            'message' => 'Success get data',
            'question' => [
                'uuid' => $question->uuid,
                'title' => $question->title,
                'question_type' => $question->question_type,
                'question' => $question->question,
                'discussion' => $question->discussion,
                'answers' => $question->answers->map(function ($answer) {
                    return [
                        'uuid' => $answer->uuid,
                        'answer' => $answer->answer,
                        'is_correct' => $answer->is_correct,
                    ];
                })->values(),
            ],
        ], 200);
    }

    public function reply(Request $request, $uuid): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'reply' => 'required|string|max:50000',
        ], [
            'reply.required' => 'Balasan tidak boleh kosong',
            'reply.max' => 'Balasan terlalu panjang',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $report = QuestionReport::find($uuid);
        if (!$report) {
            return response()->json(['message' => 'Data not found'], 404);
        }

        $reply = RichTextSanitizer::clean($request->reply);
        if (!RichTextSanitizer::hasContent($reply)) {
            return response()->json(['message' => 'Balasan tidak boleh kosong'], 422);
        }

        $admin = JWTAuth::parseToken()->authenticate();

        $report->update([
            'reply' => $reply,
            'replied_by' => $admin->uuid,
            'replied_at' => Carbon::now(),
            'status' => QuestionReport::STATUS_ANSWERED,
        ]);

        $report->load(['user:uuid,name,email', 'question:uuid,title,question_type,type', 'test:uuid,title', 'replier:uuid,name']);

        return response()->json([
            'message' => 'Balasan berhasil disimpan',
            'report' => $this->present($report),
        ], 200);
    }

    private function present(QuestionReport $report)
    {
        return [
            'uuid' => $report->uuid,
            'source_type' => $report->source_type,
            'status' => $report->status,
            'content' => $report->content,
            'reply' => $report->reply,
            'created_at' => $report->created_at,
            'replied_at' => $report->replied_at,
            'replied_by' => $report->replier ? $report->replier->name : null,
            'user' => $report->user ? [
                'name' => $report->user->name,
                'email' => $report->user->email,
            ] : null,
            'test' => $report->test ? [
                'uuid' => $report->test->uuid,
                'title' => $report->test->title,
            ] : null,
            'question' => $report->question ? [
                'uuid' => $report->question->uuid,
                'title' => $report->question->title,
                'question_type' => $report->question->question_type,
                'type' => $report->question->type,
            ] : null,
        ];
    }
}
