<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Broadcast;

use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Announcements\AnnouncementController;
use App\Http\Controllers\Api\Profile\OrientationController;
use App\Http\Controllers\Api\Organization\EmployeeController;
use App\Http\Controllers\Api\Skills\SkillController;
use App\Http\Controllers\Api\Skills\SkillAssessmentController;
use App\Http\Controllers\Api\Skills\SkillRecommendationController;
use App\Http\Controllers\Api\Skills\DevelopmentPlanController;
use App\Http\Controllers\Api\Skills\SkillGapAnalysisController;
use App\Http\Controllers\Api\Organization\DepartmentController;
use App\Http\Controllers\Api\Organization\DivisionController;
use App\Http\Controllers\Api\Positions\SalaryGradeController;
use App\Http\Controllers\Api\Positions\StepIncrementController;
use App\Http\Controllers\Api\Positions\PlantillaPositionController;
use App\Http\Controllers\Api\PersonnelSchedule\PersonnelScheduleController;
use App\Http\Controllers\Api\PersonnelSchedule\DepartmentDatabaseController;
use App\Http\Controllers\Api\Recruitment\PlantillaPosting\PlantillaPostingController;
use App\Http\Controllers\Api\Recruitment\PlantillaPosting\PlantillaApplicationInterviewController;
use App\Http\Controllers\Api\Organization\EmployeeDepartmentAssignmentController;
use App\Http\Controllers\Api\Organization\ManpowerMappingController;
use App\Http\Controllers\Api\Organization\EmployeeAssignmentController;
use App\Http\Controllers\Api\RBAC\UserController;
use App\Http\Controllers\Api\RBAC\RoleController;
use App\Http\Controllers\Api\Profile\ProfileController;
use App\Http\Controllers\Api\Account\AccountController;
use App\Http\Controllers\Api\Notifications\NotificationController;
use App\Http\Controllers\Api\Training\TrainingController;
use App\Http\Controllers\Api\RBAC\AuditLogController;
use App\Http\Controllers\Api\Recruitment\Hiring\ApplicantController;
use App\Http\Controllers\Api\Recruitment\Hiring\ApplicantDocumentController;
use App\Http\Controllers\Api\Recruitment\Hiring\InterviewController;
use App\Http\Controllers\Api\Recruitment\Hiring\HiringEventController;
use App\Http\Controllers\Api\Recruitment\Hiring\ContractController;
use App\Http\Controllers\Api\Recruitment\Hiring\OnboardingController;
use App\Http\Controllers\Api\Recruitment\Hiring\PlantillaOnboardingController;
use App\Http\Controllers\Api\Positions\CosPositionController;
use App\Http\Controllers\Api\Positions\ConsultantPositionController;
use App\Http\Controllers\Api\System\HolidayController;
use App\Http\Controllers\Api\Reports\ReportController;
use App\Http\Controllers\Api\Reports\ReleaseController;
use App\Http\Controllers\Api\Recruitment\PlantillaPosting\DocumentCommentController;
use App\Http\Controllers\Api\AiChat\AiChatController;
use App\Http\Controllers\Api\TaskMonitoring\SprintController as TaskSprintController;
use App\Http\Controllers\Api\TaskMonitoring\TaskCommentController;
use App\Http\Controllers\Api\TaskMonitoring\TaskController;
use App\Http\Controllers\Api\TaskMonitoring\TaskLookupController;
use App\Http\Controllers\Api\TaskMonitoring\TaskSubtaskController;

// ─── Leave Management ─────────────────────────────────────────────────────
use App\Http\Controllers\Api\Leave\LeaveTypeController;
use App\Http\Controllers\Api\Leave\LeaveRequestController;
use App\Http\Controllers\Api\Leave\LeaveApprovalController;
use App\Http\Controllers\Api\Leave\LeaveBalanceController;
use App\Http\Controllers\Api\Leave\LeaveCalendarController;
use App\Http\Controllers\Api\Leave\LeaveDashboardController;
use App\Http\Controllers\Api\Leave\HolidayController as LeaveHolidayController; 
use App\Http\Controllers\Api\Leave\WorkSuspensionController;

// ─── Public Routes ─────────────────────────────────────────────────────
Route::post('/login',          [AuthController::class, 'login'])
      ->middleware('throttle:5,1');
Route::post('/register',       [AuthController::class, 'register']);
Route::post('/check-username', [AuthController::class, 'checkUsername']);
// ─── Broadcasting Auth ─────────────────────────────────────────────────────
Route::post('/broadcasting/auth', function (\Illuminate\Http\Request $request) {
    return Broadcast::auth($request);
})->middleware('auth:sanctum');
// ─── Authenticated Routes ─────────────────────────────────────────────────────
Route::middleware(['auth:sanctum'])->group(function () {
// ─── Auth ─────────────────────────────────────────────────────
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me',      [AuthController::class, 'me']);
    Route::post('/orientation/complete', [OrientationController::class, 'complete']);
// ─── Profile ─────────────────────────────────────────────────────
    Route::prefix('profile')->group(function () {
        Route::get('/status',    [ProfileController::class, 'status']);
        Route::post('/complete', [ProfileController::class, 'complete']);
    });
// ─── My Account (self-service: contact number, e-signatures) ──────────────
    Route::prefix('account')->name('account.')->group(function () {
        Route::put('/profile',   [AccountController::class, 'updateProfile']);
        Route::get('/signatures', [AccountController::class, 'signatures']);
        Route::get('/activity',   [AccountController::class, 'activity']);
        Route::post('/signatures/{type}', [AccountController::class, 'uploadSignature'])
            ->whereIn('type', ['primary', 'countersign']);
        Route::delete('/signatures/{type}', [AccountController::class, 'deleteSignature'])
            ->whereIn('type', ['primary', 'countersign'])
            ->name('signatures.delete');
        Route::get('/signatures/{type}/preview', [AccountController::class, 'previewSignature'])
            ->whereIn('type', ['primary', 'countersign'])
            ->name('signatures.preview');
    });
// ─── Users ─────────────────────────────────────────────────────
    Route::get('/users',                    [UserController::class, 'index']);
    Route::get('/pending-users',            [UserController::class, 'pendingUsers']);
    Route::get('/pending-users/count',      [UserController::class, 'pendingCount']);
    Route::patch('/users/{user}/activate',  [UserController::class, 'activate']);
    Route::post('/users/bulk-activate',     [UserController::class, 'bulkActivate']);
    Route::get('/approved-users',           [UserController::class, 'approvedUsers']);
    Route::get('/permissions',              [UserController::class, 'permissions']);
    Route::put('/users/{user}/permissions', [UserController::class, 'updatePermissions']);
    Route::put('/users/{user}/role',        [UserController::class, 'updateRole']);
// ─── Roles ─────────────────────────────────────────────────────
    Route::get('/roles',        [RoleController::class, 'index']);
    Route::post('/roles',       [RoleController::class, 'store']);
    Route::get('/roles/{role}', [RoleController::class, 'show']);
    Route::put('/roles/{role}', [RoleController::class, 'update']);
    Route::delete('/roles/{role}', [RoleController::class, 'destroy']);
// ─── Audit Logs ─────────────────────────────────────────────────────
    Route::get('/audit-logs', [AuditLogController::class, 'index']);
// ─── Announcements ─────────────────────────────────────────────────────
Route::prefix('announcements')->middleware('throttle:announcements')->group(function () {
    Route::get('/',                          [AnnouncementController::class, 'index']);
    Route::post('/',                         [AnnouncementController::class, 'store']);
    Route::get('/{announcement}',            [AnnouncementController::class, 'show']);
    Route::put('/{announcement}',            [AnnouncementController::class, 'update']);
    Route::delete('/{announcement}',         [AnnouncementController::class, 'destroy']);
    Route::post('/{announcement}/pin',       [AnnouncementController::class, 'togglePin']);
    Route::post('/{announcement}/archive',   [AnnouncementController::class, 'toggleArchive']);
    Route::post('/{announcement}/view',      [AnnouncementController::class, 'markViewed']);
    Route::post('/{announcement}/react',     [AnnouncementController::class, 'react']);
    Route::get('/{announcement}/comments',   [AnnouncementController::class, 'comments']);
    Route::post('/{announcement}/comments',  [AnnouncementController::class, 'addComment']);
    Route::put('/comments/{comment}',        [AnnouncementController::class, 'updateComment']);
    Route::delete('/comments/{comment}',     [AnnouncementController::class, 'deleteComment']);
    Route::get('/{announcement}/viewers',    [AnnouncementController::class, 'viewers']);
});
// ─── Announcement Attachments ─────────────────────────────────────────────────────
Route::prefix('announcement-attachments')->middleware('throttle:announcements')->group(function () {
    Route::get('/{attachment}/download', [AnnouncementController::class, 'downloadAttachment']);
    Route::delete('/{attachment}',        [AnnouncementController::class, 'destroyAttachment']);
});
// ─── Employees ─────────────────────────────────────────────────────
    Route::get('/employees/non-root',                                     [EmployeeController::class, 'nonRoot']);
    Route::get('/employees/gender-count',                                 [EmployeeController::class, 'genderCount']);
    Route::get('/employees/{employee}/avatar',                            [EmployeeController::class, 'avatar']);
    Route::get('/team',                                                   [EmployeeController::class, 'team']);
    Route::get('/employees/{employee}/pending-plantilla-provision',       [EmployeeController::class, 'pendingPlantillaProvision']);
    Route::get('/employees/{employee}/signatures/{type}/preview',         [AccountController::class, 'previewEmployeeSignature'])
        ->whereIn('type', ['primary', 'countersign'])
        ->name('employees.signatures.preview');
// ─── Employee Department Assignments ─────────────────────────────────────────────────────
    Route::apiResource(
        'employees.department-assignments',
        EmployeeDepartmentAssignmentController::class
    )->only(['index', 'store', 'update', 'destroy']);
// ─── Skills ─────────────────────────────────────────────────────
    Route::get('/skills/all', [SkillController::class, 'all']);
    Route::apiResources(['skills' => SkillController::class,]);
// ─── Skill Assessments ─────────────────────────────────────────────────────
    Route::prefix('skill-assessments')->group(function () {
        Route::get('/',                          [SkillAssessmentController::class, 'index']);
        Route::post('/',                         [SkillAssessmentController::class, 'store']);
        Route::get('/employee/{employee}',       [SkillAssessmentController::class, 'byEmployee']);
        Route::get('/{skillAssessment}',         [SkillAssessmentController::class, 'show']);
        Route::put('/{skillAssessment}',         [SkillAssessmentController::class, 'update']);
        Route::delete('/{skillAssessment}',      [SkillAssessmentController::class, 'destroy']);
        Route::post('/{skillAssessment}/submit', [SkillAssessmentController::class, 'submit']);
        Route::post('/{skillAssessment}/review', [SkillAssessmentController::class, 'review']);
    });
// ─── Skill Recommendations ─────────────────────────────────────────────────────
    Route::prefix('skill-recommendations')->group(function () {
        Route::get('/',                         [SkillRecommendationController::class, 'index']);
        Route::post('/',                        [SkillRecommendationController::class, 'store']);
        Route::get('/skill/{skillId}',          [SkillRecommendationController::class, 'bySkill']);
        Route::get('/{skillRecommendation}',    [SkillRecommendationController::class, 'show']);
        Route::put('/{skillRecommendation}',    [SkillRecommendationController::class, 'update']);
        Route::delete('/{skillRecommendation}', [SkillRecommendationController::class, 'destroy']);
    });
// ─── Development Plans ─────────────────────────────────────────────────────
    Route::prefix('development-plans')->group(function () {
        Route::get('/',                             [DevelopmentPlanController::class, 'index']);
        Route::post('/',                            [DevelopmentPlanController::class, 'store']);
        Route::get('/employee/{employee}',          [DevelopmentPlanController::class, 'byEmployee']);
        Route::get('/{developmentPlan}',            [DevelopmentPlanController::class, 'show']);
        Route::put('/{developmentPlan}',            [DevelopmentPlanController::class, 'update']);
        Route::delete('/{developmentPlan}',         [DevelopmentPlanController::class, 'destroy']);
        Route::patch('/{developmentPlan}/progress', [DevelopmentPlanController::class, 'updateProgress']);
        Route::patch('/{developmentPlan}/complete', [DevelopmentPlanController::class, 'complete']);
    });
// ─── Skill Gap Analysis ─────────────────────────────────────────────────────
    Route::prefix('skill-gap-analysis')->group(function () {
        Route::get('/{skillAssessment}',               [SkillGapAnalysisController::class, 'generate']);
        Route::post('/{skillAssessment}/create-plans', [SkillGapAnalysisController::class, 'createPlans']);
        Route::get('/department/{departmentId}/stats', [SkillGapAnalysisController::class, 'departmentStats']);
        Route::get('/employee/{employee}/summary',     [SkillGapAnalysisController::class, 'employeeSummary']);
        Route::get('/export/{skillAssessment}',        [SkillGapAnalysisController::class, 'export']);
    });
// ─── Lightweight Options (dropdown/filter reference data — any authenticated user) ─────
    Route::get('/departments/options',   [DepartmentController::class, 'options']);
    Route::get('/departments/types',     [DepartmentController::class, 'types']);
    Route::get('/divisions/options',     [DivisionController::class, 'options']);
    Route::get('/divisions/types',       [DivisionController::class, 'types']);
    Route::get('/salary-grades/options', [SalaryGradeController::class, 'options']);
// ─── Core API Resources ─────────────────────────────────────────────────────
    Route::apiResources([
        'departments'     => DepartmentController::class,
        'divisions'       => DivisionController::class,
        'employees'       => EmployeeController::class,
        'salary-grades'   => SalaryGradeController::class,
        'step-increments' => StepIncrementController::class,
    ]);
// ─── Plantilla Positions ─────────────────────────────────────────────────────
    Route::prefix('plantilla-positions')->group(function () {
        Route::get('/',  [PlantillaPositionController::class, 'index']);
        Route::post('/', [PlantillaPositionController::class, 'store']);
        Route::post('/add-slots',    [PlantillaPositionController::class, 'addSlots']);
        Route::post('/bulk-delete',  [PlantillaPositionController::class, 'bulkDelete']);
        Route::post('/bulk-restore', [PlantillaPositionController::class, 'bulkRestore']);
        Route::get('/summary/all',     [PlantillaPositionController::class, 'summary']);
        Route::get('/available/items', [PlantillaPositionController::class, 'availableItems']);
        Route::get('/{plantillaPosition}/steps',         [PlantillaPositionController::class, 'steps']);
        Route::get('/{plantillaPosition}/salary-config', [PlantillaPositionController::class, 'salaryConfig']);
        Route::get('/{plantillaPosition}/history',       [PlantillaPositionController::class, 'history']);
        Route::patch('/{id}/restore',                    [PlantillaPositionController::class, 'restore']);
        Route::get('/{plantillaPosition}',    [PlantillaPositionController::class, 'show']);
        Route::patch('/{plantillaPosition}',  [PlantillaPositionController::class, 'update']);
        Route::delete('/{plantillaPosition}', [PlantillaPositionController::class, 'destroy']);
    });
// ─── Personnel Schedule + Department Database (standalone, not linked to other modules) ─────────────────────────────────────────────────────
    Route::prefix('plantilla-schedule')->group(function () {
        Route::get('/',                  [PersonnelScheduleController::class, 'index']);
        Route::get('/employee-options',  [PersonnelScheduleController::class, 'employeeOptions']);
        Route::patch('/lines/{line}',    [PersonnelScheduleController::class, 'updateLine']);
        Route::put('/slots/{slot}/assignee',    [PersonnelScheduleController::class, 'assign']);
        Route::delete('/slots/{slot}/assignee', [PersonnelScheduleController::class, 'unassign']);

        Route::post('/divisions',             [DepartmentDatabaseController::class, 'storeDivision']);
        Route::patch('/divisions/{division}', [DepartmentDatabaseController::class, 'updateDivision']);
        Route::delete('/divisions/{division}', [DepartmentDatabaseController::class, 'destroyDivision']);

        Route::post('/units',          [DepartmentDatabaseController::class, 'storeUnit']);
        Route::patch('/units/{unit}',  [DepartmentDatabaseController::class, 'updateUnit']);
        Route::delete('/units/{unit}', [DepartmentDatabaseController::class, 'destroyUnit']);
    });
// ─── Plantilla Postings (job posting + applications for vacant plantilla items) ─────────────────────────────────────────────────────
    Route::prefix('plantilla-postings')->group(function () {
        Route::get('/available',       [PlantillaPostingController::class, 'available']);
        Route::get('/vacant-items',    [PlantillaPostingController::class, 'vacantItems']);
        Route::get('/my-applications', [PlantillaPostingController::class, 'myApplications']);
        Route::get('/',  [PlantillaPostingController::class, 'index']);
        Route::post('/', [PlantillaPostingController::class, 'store']);
        Route::post('/{plantillaPosting}/apply',       [PlantillaPostingController::class, 'apply']);
        Route::get('/{plantillaPosting}/applications', [PlantillaPostingController::class, 'applications']);
        Route::get('/{plantillaPosting}',    [PlantillaPostingController::class, 'show']);
        Route::patch('/{plantillaPosting}',  [PlantillaPostingController::class, 'update']);
        Route::delete('/{plantillaPosting}', [PlantillaPostingController::class, 'destroy']);
    });
    // Cross-posting application management (list-all was previously missing)
    Route::get('/plantilla-posting-applications', [PlantillaPostingController::class, 'allApplications']);
    Route::get('/plantilla-posting-applications/{application}/qualifications', [PlantillaPostingController::class, 'qualifications']);
    Route::patch('/plantilla-posting-applications/{application}/review', [PlantillaPostingController::class, 'reviewApplication']);
    Route::post('/plantilla-posting-applications/{application}/documents', [PlantillaPostingController::class, 'uploadDocuments']);
    Route::get('/plantilla-posting-applications/documents/{document}/download', [PlantillaPostingController::class, 'downloadDocument']);
    // Document review comments (general notes, no positioning — works for any file type)
    Route::get('/plantilla-posting-applications/documents/{document}/comments', [DocumentCommentController::class, 'index']);
    Route::post('/plantilla-posting-applications/documents/{document}/comments', [DocumentCommentController::class, 'store']);
    Route::patch('/plantilla-posting-applications/comments/{comment}', [DocumentCommentController::class, 'update']);
    Route::delete('/plantilla-posting-applications/comments/{comment}', [DocumentCommentController::class, 'destroy']);
// ─── Plantilla Application Interviews (internal applicant interview stage — separate from external Hiring pipeline) ─────────────────────────────────────────────────────
    Route::prefix('plantilla-applications')->group(function () {
        Route::get('/interviews',              [PlantillaApplicationInterviewController::class, 'index']);
        Route::get('/{application}/interview', [PlantillaApplicationInterviewController::class, 'show']);
        Route::put('/{application}/interview', [PlantillaApplicationInterviewController::class, 'update']);
    });
// ─── COS Positions ─────────────────────────────────────────────────────
    Route::prefix('cos-positions')->group(function () {
        Route::get('/',                 [CosPositionController::class, 'index']);
        Route::post('/',                [CosPositionController::class, 'store']);
        Route::get('/{cosPosition}',    [CosPositionController::class, 'show']);
        Route::get('/{cosPosition}/employees', [CosPositionController::class, 'employees']);
        Route::put('/{cosPosition}',    [CosPositionController::class, 'update']);
        Route::delete('/{cosPosition}', [CosPositionController::class, 'destroy']);
    });
// ─── Consultant Positions ─────────────────────────────────────────────────────
    Route::prefix('consultant-positions')->group(function () {
        Route::get('/',                        [ConsultantPositionController::class, 'index']);
        Route::post('/',                       [ConsultantPositionController::class, 'store']);
        Route::get('/{consultantPosition}',    [ConsultantPositionController::class, 'show']);
        Route::get('/{consultantPosition}/employees', [ConsultantPositionController::class, 'employees']);
        Route::put('/{consultantPosition}',    [ConsultantPositionController::class, 'update']);
        Route::delete('/{consultantPosition}', [ConsultantPositionController::class, 'destroy']);
    });
// ─── Notifications ─────────────────────────────────────────────────────
    Route::prefix('notifications')->group(function () {
        Route::get('/',                          [NotificationController::class, 'index']);
        Route::get('/unread-count',              [NotificationController::class, 'unreadCount']);
        Route::post('/mark-all-read',            [NotificationController::class, 'markAllRead']);
        Route::post('/{notification}/mark-read', [NotificationController::class, 'markRead']);
    });
// ─── Employee Assignments ─────────────────────────────────────────────────────
    Route::prefix('assignments')->group(function () {
        Route::get('/employee/{employee}', [EmployeeAssignmentController::class, 'index']);
        Route::post('/',                   [EmployeeAssignmentController::class, 'store']);
        Route::put('/end/{assignment}',    [EmployeeAssignmentController::class, 'end']);
        Route::delete('/{assignment}',     [EmployeeAssignmentController::class, 'destroy']);
    });
// ─── Manpower ─────────────────────────────────────────────────────
    Route::prefix('manpower')->group(function () {
        Route::get('/tree',                    [ManpowerMappingController::class, 'tree']);
        Route::get('/report',                  [ManpowerMappingController::class, 'report']);
        Route::get('/departments',             [ManpowerMappingController::class, 'departments']);
        Route::get('/department/{department}', [ManpowerMappingController::class, 'departmentDetail']);
        Route::get('/plantilla-count',         [ManpowerMappingController::class, 'plantillaCount']);
        Route::get('/cos-count',               [ManpowerMappingController::class, 'cosCount']);
        Route::get('/consultant-count',        [ManpowerMappingController::class, 'consultantCount']);
        Route::get('/vacant-count',            [ManpowerMappingController::class, 'vacantCount']);
        Route::get('/summary',                 [ManpowerMappingController::class, 'summary']);
        Route::get('/overstaffed',             [ManpowerMappingController::class, 'overstaffed']);
        Route::get('/division-analytics',      [ManpowerMappingController::class, 'divisionAnalytics']);
    });
// ─── Trainings ─────────────────────────────────────────────────────
    Route::prefix('trainings')->group(function () {
        Route::get('/summary', [TrainingController::class, 'summary']);
        Route::get('/',        [TrainingController::class, 'index']);
        Route::post('/',       [TrainingController::class, 'store']);
        Route::post('/{training}/join',                            [TrainingController::class, 'join']);
        Route::post('/{training}/participants',                    [TrainingController::class, 'assignParticipants']);
        Route::patch('/{training}/participants/{employee}',        [TrainingController::class, 'updateParticipant']);
        Route::delete('/{training}/participants/{employee}',       [TrainingController::class, 'removeParticipant']);
        Route::patch('/{training}/participants/{employee}/attend', [TrainingController::class, 'markAttendance']);
        Route::get('/{training}',    [TrainingController::class, 'show']);
        Route::put('/{training}',    [TrainingController::class, 'update']);
        Route::delete('/{training}', [TrainingController::class, 'destroy']);
    });
// ─── Hiring ─────────────────────────────────────────────────────
    Route::prefix('hiring')->group(function () {
        // Applicants
        Route::get('/applicants/summary',                              [ApplicantController::class, 'summary']);
        Route::get('/applicants',                                      [ApplicantController::class, 'index']);
        Route::post('/applicants',                                     [ApplicantController::class, 'store']);
        Route::get('/applicants/{applicant}',                          [ApplicantController::class, 'show']);
        Route::put('/applicants/{applicant}',                          [ApplicantController::class, 'update']);
        Route::delete('/applicants/{applicant}',                       [ApplicantController::class, 'destroy']);
        Route::post('/applicants/{applicant}/move-to-onboarding',      [ApplicantController::class, 'moveToOnboarding']);
        // Documents
        Route::get('/applicants/{applicant}/documents',                    [ApplicantDocumentController::class, 'index']);
        Route::post('/applicants/{applicant}/documents',                   [ApplicantDocumentController::class, 'store']);
        Route::put('/applicants/{applicant}/documents/{document}',         [ApplicantDocumentController::class, 'update']);
        Route::delete('/applicants/{applicant}/documents/{document}',      [ApplicantDocumentController::class, 'destroy']);
        // Interviews
        Route::get('/interviews',                                                         [InterviewController::class, 'index']);
        Route::get('interviews/plantilla-application/{plantillaPostingApplication}',      [InterviewController::class, 'showForPlantillaApplication']);
        Route::put('interviews/plantilla-application/{plantillaPostingApplication}',      [InterviewController::class, 'updateForPlantillaApplication']);
        Route::get('/applicants/{applicant}/interview',                                   [InterviewController::class, 'show']);
        Route::put('/applicants/{applicant}/interview',                                   [InterviewController::class, 'update']);
        // Events / Calendar
        Route::get('/events',                       [HiringEventController::class, 'index']);
        Route::post('/events',                      [HiringEventController::class, 'store']);
        Route::put('/events/{hiringEvent}',         [HiringEventController::class, 'update']);
        Route::delete('/events/{hiringEvent}',      [HiringEventController::class, 'destroy']);
        // Contracts
        Route::get('/contracts',                                    [ContractController::class, 'index']);
        Route::post('/contracts',                                   [ContractController::class, 'store']);
        Route::put('/contracts/{contract}',                         [ContractController::class, 'update']);
        Route::delete('/contracts/{contract}',                      [ContractController::class, 'destroy']);
        Route::patch('/contracts/{contract}/auto-renewal',          [ContractController::class, 'updateAutoRenewal']);
        Route::post('/contracts/{contract}/manual-renew',           [ContractController::class, 'manualRenew']);
    });
// ─── Onboarding  ─────────────────────────────────────────────────────
    Route::prefix('onboarding')->group(function () {
        Route::get('/summary',              [OnboardingController::class, 'summary']);
        Route::get('/',                     [OnboardingController::class, 'index']);
        Route::post('/',                    [OnboardingController::class, 'store']);
        Route::get('/{onboarding}',         [OnboardingController::class, 'show']);
        Route::put('/{onboarding}',         [OnboardingController::class, 'update']);
        Route::delete('/{onboarding}',      [OnboardingController::class, 'destroy']);
        // Tasks
        Route::post('/{onboarding}/tasks',                     [OnboardingController::class, 'addTask']);
        Route::patch('/{onboarding}/tasks/{task}/toggle',      [OnboardingController::class, 'toggleTask']);
        Route::put('/{onboarding}/tasks/{task}',               [OnboardingController::class, 'updateTask']);
        Route::delete('/{onboarding}/tasks/{task}',            [OnboardingController::class, 'deleteTask']);
    });
// --- Plantilla (PSB) Onboarding ---
    Route::prefix('plantilla-onboarding')->group(function () {
        Route::get('/summary',              [PlantillaOnboardingController::class, 'summary']);
        Route::get('/',                     [PlantillaOnboardingController::class, 'index']);
        Route::put('/{onboarding}',         [PlantillaOnboardingController::class, 'update']);
        Route::delete('/{onboarding}',      [PlantillaOnboardingController::class, 'destroy']);
        Route::post('/{onboarding}/tasks',                     [PlantillaOnboardingController::class, 'addTask']);
        Route::patch('/{onboarding}/tasks/{task}/toggle',      [PlantillaOnboardingController::class, 'toggleTask']);
        Route::put('/{onboarding}/tasks/{task}',               [PlantillaOnboardingController::class, 'updateTask']);
        Route::delete('/{onboarding}/tasks/{task}',            [PlantillaOnboardingController::class, 'deleteTask']);
    });
// ─── Holidays ─────────────────────────────────────────────────────
    Route::prefix('holidays')->group(function () {
        // !! Static segments before wildcards !!
        Route::get('/current',                          [HolidayController::class, 'current']);
        Route::get('/check',                            [HolidayController::class, 'checkDate']);
        Route::get('/next',                             [HolidayController::class, 'next']);
        Route::get('/search',                           [HolidayController::class, 'search']);
        Route::delete('/cache/{year?}',                 [HolidayController::class, 'clearCache']);
        Route::get('/range/{startYear}/{endYear}',      [HolidayController::class, 'getRange']);
        Route::get('/{year}',                           [HolidayController::class, 'getByYear']);
    });
// ─── Reports ─────────────────────────────────────────────────────
    Route::prefix('reports')->group(function () {
        Route::get('/',            [ReportController::class, 'index']);
        Route::post('/',           [ReportController::class, 'store']);
        Route::get('/resolved/unassigned', [ReleaseController::class, 'unassignedResolved']);
        Route::get('/{report}',    [ReportController::class, 'show']);
        Route::put('/{report}',    [ReportController::class, 'update']);
        Route::delete('/{report}', [ReportController::class, 'destroy']);
    });
// ─── Releases ─────────────────────────────────────────────────────
    Route::prefix('releases')->group(function () {
        Route::get('/',             [ReleaseController::class, 'index']);
        Route::get('/{release}',    [ReleaseController::class, 'show']);
        Route::post('/',           [ReleaseController::class, 'store']);
        Route::delete('/{release}', [ReleaseController::class, 'destroy']);
    });
// ─── AI Chat (Ollama-backed assistant) ─────────────────────────────────────────────────────
    Route::prefix('ai-chat')->middleware('throttle:ai-chat')->group(function () {
        Route::get('/health', [AiChatController::class, 'health']);
        Route::post('/send',  [AiChatController::class, 'send']);
    });
// ─── Task Monitoring ─────────────────────────────────────────────────────
    Route::prefix('task-monitoring')
        ->middleware('permission:task_monitoring.view')
        ->group(function () {
            Route::get('/meta',                  TaskLookupController::class);
            Route::get('/sprints',               [TaskSprintController::class, 'index']);
            Route::get('/tasks',                 [TaskController::class, 'index']);
            Route::get('/tasks/{task}',          [TaskController::class, 'show']);
            Route::post('/tasks',                [TaskController::class, 'store'])->middleware('throttle:60,1');
            Route::patch('/tasks/{task}',        [TaskController::class, 'update'])->middleware('throttle:120,1');
            Route::post('/tasks/{task}/comments', [TaskCommentController::class, 'store'])->middleware('throttle:60,1');
            Route::post('/tasks/{task}/subtasks', [TaskSubtaskController::class, 'store'])->middleware('throttle:60,1');
            Route::patch('/subtasks/{subtask}',  [TaskSubtaskController::class, 'update'])->middleware('throttle:120,1');

            Route::middleware('throttle:30,1')->group(function () {
                Route::post('/sprints',                    [TaskSprintController::class, 'store']);
                Route::put('/sprints/{sprint}',            [TaskSprintController::class, 'update']);
                Route::post('/sprints/{sprint}/start',     [TaskSprintController::class, 'start']);
                Route::post('/sprints/{sprint}/complete',  [TaskSprintController::class, 'complete']);
            });
        });
// ─── Leave Management ─────────────────────────────────────────────────────
    Route::prefix('leave')->group(function () {
        Route::get('/types',                  [LeaveTypeController::class, 'index']);
        Route::post('/types',                 [LeaveTypeController::class, 'store']);
        Route::put('/types/{leaveType}',      [LeaveTypeController::class, 'update']);
        Route::delete('/types/{leaveType}',   [LeaveTypeController::class, 'destroy']);
        Route::get('/holidays',               [LeaveHolidayController::class, 'index']);
        Route::post('/holidays',              [LeaveHolidayController::class, 'store']);
        Route::put('/holidays/{holiday}',     [LeaveHolidayController::class, 'update']);
        Route::delete('/holidays/{holiday}',  [LeaveHolidayController::class, 'destroy']);
        // calendar view for leave requests and holidays (for all employees, for a given month)
        Route::get('/calendar', [LeaveCalendarController::class, 'index']);
        // dashboard views for leave requests and approvals (personal, overview, activity)
        Route::get('/dashboard/personal',      [LeaveDashboardController::class, 'personal']);
        Route::get('/dashboard/recent',        [LeaveDashboardController::class, 'recent']);
        Route::get('/dashboard/overview',      [LeaveDashboardController::class, 'overview']);
        Route::get('/dashboard/activity',      [LeaveDashboardController::class, 'activity']);
        // leave balances and adjustments
        Route::get('/balances/roster',                                     [LeaveBalanceController::class, 'roster']);
        Route::get('/employees/{employee}/balances',                        [LeaveBalanceController::class, 'forEmployee']);
        Route::post('/employees/{employee}/balances/{leaveType}/credits',   [LeaveBalanceController::class, 'setCredits']);
        Route::delete('/employees/{employee}/balances/{leaveType}/credits', [LeaveBalanceController::class, 'resetCredits']);
        Route::get('/balances',                                             [LeaveBalanceController::class, 'index']);
        Route::post('/balances/adjust',                                     [LeaveBalanceController::class, 'adjust']);
        // Leave Requests
        Route::get('/requests', [LeaveRequestController::class, 'index']);
        Route::get('/requests/{leave_request}', [LeaveRequestController::class, 'show']);
        Route::post('/requests/{leave_request}/cancel', [LeaveRequestController::class, 'cancel']);
        Route::post('/requests/{leave_request}/retract', [LeaveRequestController::class, 'retract']);
        Route::post('/requests/{leave_request}/resubmit', [LeaveRequestController::class, 'resubmit']);
        Route::post('/requests/{leave_request}/reschedule', [LeaveRequestController::class, 'reschedule']);
        // Draft Requests
        Route::put('/requests/{leave_request}/draft', [LeaveRequestController::class, 'updateDraft']);
        Route::delete('/requests/{leave_request}/draft', [LeaveRequestController::class, 'destroyDraft']);
        Route::post('/requests/{leave_request}/submit', [LeaveRequestController::class, 'submitDraft']);
        // Leave Request Creation
        Route::middleware('throttle:leave-submissions')->group(function () {
            Route::post('/requests', [LeaveRequestController::class, 'store']);
            Route::post('/requests/draft', [LeaveRequestController::class, 'saveDraft']);
        });
        // Work Suspensions
        Route::get('/suspensions', [WorkSuspensionController::class, 'index']);
        Route::post('/suspensions', [WorkSuspensionController::class, 'store']);
        // Documents
        Route::get(
            '/requests/{leave_request}/documents/{document}/download',
            [LeaveRequestController::class, 'downloadDocument']
        );
        // Leave Approvals
        Route::get('/approvals/pending', [LeaveApprovalController::class, 'pending']);
        Route::get('/approvals/recent-decisions', [LeaveApprovalController::class, 'recentDecisions']);
        Route::post('/approvals/{leave_request}/act', [LeaveApprovalController::class, 'act']);
        Route::post('/approvals/bulk-approve', [LeaveApprovalController::class, 'bulkApprove']);
    });

});

// ─── DTR / Face Attendance ────────────────────────────────────────────
require __DIR__.'/dtr.php';