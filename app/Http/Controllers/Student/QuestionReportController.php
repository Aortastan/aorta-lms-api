<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\LessonQuiz;
use App\Models\PretestPosttest;
use App\Models\QuestionReport;
use App\Models\StudentPretestPosttest;
use App\Models\StudentQuiz;
use App\Models\StudentTryout;
use App\Models\TryoutSegmentTest;
use App\Services\RichTextSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Tymon\JWTAuth\Facades\JWTAuth;

class QuestionReportController extends Controller
{
    const MAX_PENDING_PER_QUESTION = 5;

    public function index($type, $attempt_uuid): JsonResponse
    {
        $user = JWTAuth::parseToken()->authenticate();

        $attempt = $this->findAttempt($type, $attempt_uuid, $user->uuid);
        if ($attempt == null) {
            return response()->json(['message' => 'Tes tidak ditemukan'], 404);
        }

        $reports = QuestionReport::where('user_uuid', $user->uuid)
            ->whereIn('question_uuid', $attempt['question_uuids'])
            ->orderBy('created_at')
            ->get();

        return response()->json([
            'message' => 'Success get data',
            'reports' => $reports->map(function ($report) {
                return $this->present($report);
            })->values(),
        ], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'type' => 'required|string|in:' . implode(',', QuestionReport::SOURCE_TYPES),
            'attempt_uuid' => 'required|string|max:64',
            'question_uuid' => 'required|string|max:64',
            'content' => 'required|string|max:50000',
        ], [
            'content.required' => 'Isi report tidak boleh kosong',
            'content.max' => 'Isi report terlalu panjang',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $user = JWTAuth::parseToken()->authenticate();

        $attempt = $this->findAttempt($request->type, $request->attempt_uuid, $user->uuid);
        if ($attempt == null) {
            return response()->json(['message' => 'Tes tidak ditemukan'], 404);
        }

        if (!in_array($request->question_uuid, $attempt['question_uuids'], true)) {
            return response()->json(['message' => 'Soal tidak ditemukan di percobaan ini'], 422);
        }

        $content = RichTextSanitizer::clean($request->content);
        if (!RichTextSanitizer::hasContent($content)) {
            return response()->json(['message' => 'Isi report tidak boleh kosong'], 422);
        }

        $pending = QuestionReport::where([
            'user_uuid' => $user->uuid,
            'question_uuid' => $request->question_uuid,
            'status' => QuestionReport::STATUS_PENDING,
        ])->count();

        if ($pending >= self::MAX_PENDING_PER_QUESTION) {
            return response()->json(['message' => 'Masih ada ' . $pending . ' report soal ini yang menunggu jawaban admin'], 422);
        }

        $report = QuestionReport::create([
            'user_uuid' => $user->uuid,
            'question_uuid' => $request->question_uuid,
            'test_uuid' => $attempt['test_uuid'],
            'source_type' => $request->type,
            'attempt_uuid' => $request->attempt_uuid,
            'content' => $content,
            'status' => QuestionReport::STATUS_PENDING,
        ]);

        return response()->json([
            'message' => 'Report berhasil dikirim',
            'report' => $this->present($report->fresh()),
        ], 201);
    }

    private function findAttempt($type, $attemptUuid, $userUuid)
    {
        $attempt = null;
        $testUuid = null;

        if ($type === 'tryout') {
            $attempt = StudentTryout::select('uuid', 'package_test_uuid', 'data_question')
                ->where(['uuid' => $attemptUuid, 'user_uuid' => $userUuid])->first();
            if ($attempt) {
                $testUuid = TryoutSegmentTest::where('uuid', $attempt->package_test_uuid)->value('test_uuid');
            }
        } elseif ($type === 'posttest') {
            $attempt = StudentPretestPosttest::select('uuid', 'pretest_posttest_uuid', 'data_question')
                ->where(['uuid' => $attemptUuid, 'user_uuid' => $userUuid])->first();
            if ($attempt) {
                $testUuid = PretestPosttest::where('uuid', $attempt->pretest_posttest_uuid)->value('test_uuid');
            }
        } elseif ($type === 'quizzes') {
            $attempt = StudentQuiz::select('uuid', 'lesson_quiz_uuid', 'data_question')
                ->where(['uuid' => $attemptUuid, 'user_uuid' => $userUuid])->first();
            if ($attempt) {
                $testUuid = LessonQuiz::where('uuid', $attempt->lesson_quiz_uuid)->value('test_uuid');
            }
        }

        if ($attempt == null) {
            return null;
        }

        $questionUuids = collect(json_decode($attempt->data_question, true) ?: [])
            ->pluck('question_uuid')
            ->filter()
            ->unique()
            ->values()
            ->all();

        return [
            'test_uuid' => $testUuid,
            'question_uuids' => $questionUuids,
        ];
    }

    private function present(QuestionReport $report)
    {
        return [
            'uuid' => $report->uuid,
            'question_uuid' => $report->question_uuid,
            'content' => $report->content,
            'reply' => $report->reply,
            'status' => $report->status,
            'created_at' => $report->created_at,
            'replied_at' => $report->replied_at,
        ];
    }
}
