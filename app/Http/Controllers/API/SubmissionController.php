<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Submission;
use App\Models\Assignment;
use App\Models\Enrollment; // Tambahkan import ini
use App\Services\EnrollmentService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class SubmissionController extends Controller
{
    use AuthorizesRequests;

    protected $enrollmentService;

    public function __construct(EnrollmentService $enrollmentService)
    {
        $this->enrollmentService = $enrollmentService;
    }

    /**
     * @OA\Get(
     * path="/api/v1/submissions",
     * tags={"Submissions"},
     * summary="Get all submissions",
     * security={{"bearerAuth":{}}},
     * @OA\Response(response=200, description="Success")
     * )
     */
    public function index()
    {
        try {
            // Load relasi enrollment -> student -> user
            $submissions = Submission::with([
                "assignment",
                "enrollment.student.user",
            ])->get();
            return response()->json($submissions);
        } catch (\Exception $e) {
            return response()->json(
                ["message" => "Error retrieving submissions", "error" => $e->getMessage()],
                500,
            );
        }
    }

    /**
     * @OA\Post(
     * path="/api/v1/submissions",
     * tags={"Submissions"},
     * summary="Submit an assignment",
     * security={{"bearerAuth":{}}},
     * @OA\RequestBody(
     * required=true,
     * @OA\JsonContent(
     * required={"assignment_id"},
     * @OA\Property(property="assignment_id", type="integer"),
     * @OA\Property(property="file_path", type="string")
     * )
     * ),
     * @OA\Response(response=201, description="Created")
     * )
     */
    public function store(Request $request)
    {
        $user = $request->user();
        $student = $user->student;

        if (!$student) {
            return response()->json(
                ["message" => "You must be a student to submit assignments."],
                403,
            );
        }

        $request->validate([
            "assignment_id" => "required|exists:assignments,id",
            "file_path" => "nullable|string",
            "grade" => "nullable|numeric",
            "feedback" => "nullable|string",
        ]);

        // 1. Ambil data Assignment untuk tahu Course ID-nya
        $assignment = Assignment::findOrFail($request->assignment_id);

        // 2. Cari Enrollment siswa ini di Course tersebut
        $enrollment = Enrollment::where('student_id', $student->id)
            ->where('course_id', $assignment->course_id)
            ->where('status', 'active') // Opsional: pastikan status active
            ->first();

        // 3. Validasi Enrollment
        if (!$enrollment) {
            return response()->json([
                "message" => "You are not enrolled in the course for this assignment.",
                "error" => "ENROLLMENT_REQUIRED",
            ], 403);
        }

        // 4. Cek apakah sudah pernah submit (opsional, untuk mencegah double submit)
        $existingSubmission = Submission::where('enrollment_id', $enrollment->id)
            ->where('assignment_id', $assignment->id)
            ->first();

        if ($existingSubmission) {
             // Jika ingin update submission lama, gunakan logika update.
             // Jika ingin menolak:
             // return response()->json(["message" => "You have already submitted."], 422);
        }

        try {
            // 5. Simpan Submission dengan enrollment_id
            $submission = Submission::create([
                'assignment_id' => $request->assignment_id,
                'enrollment_id' => $enrollment->id, // GUNAKAN INI, BUKAN STUDENT_ID
                'file_path' => $request->file_path,
                'grade' => $request->grade,
                'feedback' => $request->feedback
            ]);

            // Load data untuk response
            $submission->load("assignment", "enrollment.student.user");
            
            return response()->json($submission, 201);
        } catch (\Exception $e) {
            return response()->json(
                ["message" => "Error creating submission", "error" => $e->getMessage()],
                500,
            );
        }
    }

    /**
     * @OA\Get(
     * path="/api/v1/submissions/{id}",
     * tags={"Submissions"},
     * summary="Get submission by ID",
     * security={{"bearerAuth":{}}},
     * @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     * @OA\Response(response=200, description="Success")
     * )
     */
    public function show(Submission $submission)
    {
        $this->authorize("view", $submission);

        // Load relasi yang benar
        $submission->load(["assignment", "enrollment.student.user"]);
        return response()->json($submission);
    }

    /**
     * @OA\Put(
     * path="/api/v1/submissions/{id}",
     * tags={"Submissions"},
     * summary="Update submission",
     * security={{"bearerAuth":{}}},
     * @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     * @OA\Response(response=200, description="Updated")
     * )
     */
    public function update(Request $request, Submission $submission)
    {
        $this->authorize("update", $submission);

        $validated = $request->validate([
            "file_path" => "nullable|string",
            "grade" => "nullable|numeric",
            "feedback" => "nullable|string",
            // assignment_id biasanya tidak boleh diubah setelah submit, tapi jika perlu, validasi ulang enrollment
        ]);

        try {
            $submission->update($validated);
            $submission->load(["assignment", "enrollment.student.user"]);
            return response()->json($submission);
        } catch (\Exception $e) {
            return response()->json(
                ["message" => "Error updating submission", "error" => $e->getMessage()],
                500,
            );
        }
    }

    /**
     * @OA\Delete(
     * path="/api/v1/submissions/{id}",
     * tags={"Submissions"},
     * summary="Delete submission",
     * security={{"bearerAuth":{}}},
     * @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     * @OA\Response(response=204, description="Deleted")
     * )
     */
    public function destroy(Submission $submission)
    {
        $this->authorize("delete", $submission);

        try {
            $submission->delete();
            return response()->json(null, 204);
        } catch (\Exception $e) {
            return response()->json(
                ["message" => "Error deleting submission", "error" => $e->getMessage()],
                500,
            );
        }
    }
}