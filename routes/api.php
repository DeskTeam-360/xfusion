<?php

use App\Http\Controllers\Api\ArpController;
use App\Http\Controllers\Api\CompanyPublicController;
use App\Http\Controllers\Api\CourseGroupPublicController;
use App\Http\Controllers\Api\ArrController;
use App\Http\Controllers\Api\IrrController;
use App\Http\Controllers\Api\OneOnOneController;
use App\Http\Controllers\Api\ParticipationChartsController;
use App\Http\Controllers\Api\QbrController;
use App\Models\CourseList;
use App\Models\Tag;
use App\Models\User;
use App\Models\WpGfEntry;
use App\Models\WpUserMeta;
use App\Models\WpPost;
use App\Models\WpPostMeta;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use KeapGeek\Keap\Facades\Keap;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Route::post('/send-mail-result', function (Request $request) {
//     $id = $request->input('id');
//     $pdfResult = $request->file('pdf_result');
//     // $data = $request->all();
//     // $user = User::find($data['user_id']);
//     // $user->update(['name'=>$data['name']]);
//     // return $user;
// });

// Simple PDF Result Save to Storage
Route::post('/save-pdf-result', function (Request $request) {
    try {
        // Validate the request (without mimes validation to avoid finfo dependency)
        $request->validate([
            'pdf_result' => 'required|file|max:10240', // 10MB max
            'user_id' => 'required|integer',
            'comment' => 'nullable|string|max:1000'
        ]);

        $pdfFile = $request->file('pdf_result');
        $userId = $request->input('user_id');
        $comment = $request->input('comment', ''); 
        $tagId = 2097;

        // Use custom file upload helper to avoid finfo dependency
        $originalName = $pdfFile->getClientOriginalName();
        
        // Validate file extension
        if (!\App\Helpers\FileUploadHelper::validateFileExtension($originalName, ['pdf'])) {
            return response()->json([
                'success' => false,
                'message' => 'Only PDF files are allowed'
            ], 422);
        }

        // Generate unique filename and upload
        $filename = \App\Helpers\FileUploadHelper::generateFilename($originalName, $userId);
        $filePath = \App\Helpers\FileUploadHelper::uploadFile($pdfFile, 'pdf-results', $filename);

        $pdfUrl = url('storage/' . $filePath);

        // Log the result (optional - you can save to database later)
        \App\Models\Log::create([
            'log' => json_encode([
                'user_id' => $userId,
                'file_path' => $filePath,
                'original_name' => $originalName,
                // 'file_size' => $pdfFile->getSize(),
                'comment' => $comment,
                'created_at' => now()
            ])
        ]);

        $user = User::find($userId);
        $contact = Keap::contact()->createOrUpdate([
            'email_addresses' => [
                [
                    'email' => $user->email,
                    'field' => 'EMAIL1',
                ],
            ],
            'custom_fields'   => [
                [
                    'id'      => '99',
                    'content' => $pdfUrl,
                ]
            ],
        ]);
        Keap::contact()->tag($contact['id'], [$tagId]);
        return response()->json([
            'success' => true,
            'message' => 'PDF result saved successfully',
            'data' => [
                'file_path' => $filePath,
                'filename' => $filename,
                'original_name' => $originalName,
                // 'file_size' => $pdfFile->getSize(),
                'comment' => $comment,
                'pdf_url' => $pdfUrl
            ]
        ]);

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Failed to save PDF result',
            'error' => $e->getMessage()
        ], 500);
    }
});


Route::post('/keap-gform/', function (Request $request) {
    $data = $request->all();
    \App\Models\Log::create(['log'=>json_encode($data)]);
    $data['user_id'] = WpGfEntry::find($data['user_id'])->created_by;
    $tag = Tag::where('name','=',$data['tag'])->first();
    $user = User::find($data['user_id']);
    $keapId = $user->meta->where('meta_key','keap_contact_id')->first();
    if ($keapId!=null){
        Keap::contact()->tag($keapId->meta_value, [$tag->id]);
    }
    $users = User::whereHas('meta',function ($q){
        $q->where('meta_key', '=', 'keap_contact_id');
    })->get();
    foreach ($users as $user){
        $wpUserMeta = WpUserMeta::where('user_id','=',$user->ID)->where('meta_key','=','keap_tags')->first();
        $keapId = WpUserMeta::where('user_id','=',$user->ID)->where('meta_key','=','keap_contact_id')->first()->meta_value;
        $tagKeaps = Keap::contact()->tags($keapId);
        foreach ($tagKeaps as $tk){
            $tag[]=$tk['tag']['id'];
        }
        $tag = implode(';',$tag);
        if ($wpUserMeta!=null){
            WpUserMeta::find($wpUserMeta->umeta_id)->update(['meta_value'=>$tag]);
        }else{
            WpUserMeta::create([
                'user_id'=>$user->ID,
                'meta_key'=>'keap_tags',
                'meta_value'=>$tag
            ]);
        }
    }
});

Route::post('/register/',function(Request $request){
    $data =  $request->all();

    if (empty($data['user_id'])) {
        return response()->json([
            'success' => false,
            'message' => 'user_id is required'
        ], 422);
    }

    $user = User::find($data['user_id']);
    if (!$user) {
        return response()->json([
            'success' => false,
            'message' => 'User not found'
        ], 404);
    }

    $contactData = [
        'email' => $user->user_email,
    ];
    if (!empty($user->first_name ?? '')) {
        $contactData['given_name'] = $user->first_name;
    }
    if (!empty($user->last_name ?? '')) {
        $contactData['family_name'] = $user->last_name;
    }

    try {
        $keapContact = \Keap::contact()->createOrUpdate([
            'given_name'      => $user->first_name,
            'family_name'     => $user->last_name,
            'email_addresses' => [
                [
                    'email' => $user->email,
                    'field' => 'EMAIL1',
                ],
            ],
            'custom_fields'   => [
                [
                    'id'      => '96',
                    'content' => $user->email,
                ],
                [
                    'id'      => '98',
                    'content' => $user->password,
                ],
            ],
        ]);

        // $keapContact = \Keap::contact()->createOrUpdate($contactData);
        if (isset($keapContact['id'])) {
            \App\Models\WpUserMeta::updateOrCreate(
                ['user_id' => $user->ID, 'meta_key' => 'keap_contact_id'],
                ['meta_value' => $keapContact['id']]
            );
            \Keap::contact()->tag($keapContact['id'], [1942]);

            return response()->json([
                'success' => true,
                'message' => 'Keap contact created and tagged',
                'data' => [
                    'keap_contact_id' => $keapContact['id'],
                    'user_id' => $user->ID,
                ]
            ], 201);
        }

        return response()->json([
            'success' => false,
            'message' => 'Failed to create Keap contact'. json_encode($keapContact)
        ], 502);
    } catch (\Throwable $e) {
        return response()->json([
            'success' => false,
            'message' => 'Registration failed',
            'error' => $e->getMessage()
        ], 500);
    }
});

Route::post('/next-course/', function (Request $request) {
    $data = $request->all();
    $dataEntry = WpGfEntry::find($data['entry_id'] ?? 0);
    if (! $dataEntry) {
        return response()->json(['status' => 'error', 'message' => 'Entry not found'], 404);
    }

    // Every form submission refreshes that person's course progress from their form entries (what the
    // "Refresh Progress" button does), so a submitted form always shows up, whatever happens below.
    $progress = null;
    try {
        $progress = app(\App\Services\CourseProgressService::class)->refreshForUser((int) $dataEntry->created_by);
        \Illuminate\Support\Facades\Log::info("next-course: entry {$dataEntry->id}, user {$dataEntry->created_by}: {$progress['message']}; topics marked ".($progress['data']['progress_entries_updated'] ?? 0));
    } catch (\Throwable $e) {
        report($e);
    }

    $userId = $dataEntry->created_by;
    $courseListRow = CourseList::where('wp_gf_form_id', $dataEntry->form_id)->first();
    $tag = $courseListRow?->keap_tag_next;
    $tag2 = $tag;


    
    $userId = $dataEntry->created_by;

    // Get user's course progress meta
    // $userMeta = $user->meta->where('meta_key', '=', '_sfwd-course_progress')->first();
    $userMeta = WpUserMeta::where('user_id', $userId)->where('meta_key', '=', '_sfwd-course_progress')->first();
    
    if (!$userMeta) {
        return response()->json([
            'status' => 'error',
            'message' => 'No course progress found for this user'
        ], 404);
    }

    $courseUser = unserialize($userMeta->meta_value);
    $updatedCount = 0;
    $totalProcessed = 0;
    $listErrors = [];
    $topicId = null;
    $courseId = null;
    $lessonId = null;

    try {
        if ($dataEntry->source_url) {
            // Extract topic name from URL pattern: %/topics/topic-name/
            if (preg_match('/\/topics\/([^\/]+)\//', $dataEntry->source_url, $matches)) {
                $topicName = $matches[1];
                $topic = WpPost::where('post_name', $topicName)->where('post_type', 'sfwd-topic')->first();
                if ($topic) {
                    $topicId = $topic->ID;
                    $lessonId = WpPostMeta::where('post_id', $topicId)->where('meta_key', '=', 'lesson_id')->first()->meta_value;
                    $courseId = WpPostMeta::where('post_id', $topicId)->where('meta_key', '=', 'course_id')->first()->meta_value;
                }
            }
            // Only when the topic was found (with a missing id this wrote a nameless entry into the progress).
            if ($topicId && $lessonId && $courseId) {
                $courseUser[$courseId]['topics'][$lessonId][$topicId] = 1;
                $updatedCount++;
            }

            // Update the user's meta value if any changes were made
            if ($updatedCount > 0) {
                $userMeta->update([
                    'meta_value' => serialize($courseUser)
                ]);
            }
        }
    } catch (\Throwable $th) {
        //throw $th;
        $listErrors[] = $th->getMessage().' '.$dataEntry->source_url;
    }


    if ($tag2==322){
        $userId = $dataEntry->created_by;
        $user =  \Corcel\Model\Meta\UserMeta::where('user_id','=',$userId)->where('meta_key','user_access')->first();
        $userAccess = $user->meta_value;
        if (str_contains($userAccess, '"sustain"')) {
            $tag2 = 322;
            if ($tag2){
                $tag = $tag2;
                $user = User::find($userId);
                $keapId = $user->meta->where('meta_key','keap_contact_id')->first();
                $keapTag = $user->meta->where('meta_key','keap_tags')->first();
                $accessTag = $user->meta->where('meta_key','access_tags')->first();
                if ($keapId!=null){
                    Keap::contact()->tag($keapId->meta_value, [$tag]);
                }
        
                if ($accessTag!=null){
                    $accessTag->update(['meta_value' => $accessTag->meta_value.";$tag"]);
                 }else{
                    WpUserMeta::create([
                        'user_id'=>$user->ID,
                        'meta_key'=>'access_tags',
                        'meta_value'=>$tag
                    ]);
                }
        
                if ($keapTag!=null){
                    $keapTag->update(['meta_value' => $keapTag->meta_value.";$tag"]);
                }else{

                    WpUserMeta::create([
                        'user_id'=>$user->ID,
                        'meta_key'=>'keap_tags',
                        'meta_value'=>$tag
                    ]);
                }
            }
        } 
        
        if (str_contains($userAccess, '"transform"')) {
            $tag2 = 1012;
            if ($tag2){
                $tag = $tag2;
                $user = User::find($userId);
                $keapId = $user->meta->where('meta_key','keap_contact_id')->first();
                $keapTag = $user->meta->where('meta_key','keap_tags')->first();
                $accessTag = $user->meta->where('meta_key','access_tags')->first();
                if ($keapId!=null){
                    Keap::contact()->tag($keapId->meta_value, [$tag]);
                }
        
                if ($accessTag!=null){
                    $accessTag->update(['meta_value' => $accessTag->meta_value.";$tag"]);
                 }else{
                    WpUserMeta::create([
                        'user_id'=>$user->ID,
                        'meta_key'=>'access_tags',
                        'meta_value'=>$tag
                    ]);
                }
        
                if ($keapTag!=null){
                    $keapTag->update(['meta_value' => $keapTag->meta_value.";$tag"]);
                }else{
                    WpUserMeta::create([
                        'user_id'=>$user->ID,
                        'meta_key'=>'keap_tags',
                        'meta_value'=>$tag
                    ]);
                }
            }
        }
    }else{
        if ($tag){
            $user = User::find($userId);
            $keapId = $user->meta->where('meta_key','keap_contact_id')->first();
            $keapTag = $user->meta->where('meta_key','keap_tags')->first();
            $accessTag = $user->meta->where('meta_key','access_tags')->first();
            if ($keapId!=null){
                Keap::contact()->tag($keapId->meta_value, [$tag]);
            }
    
            if ($accessTag!=null){
                $accessTag->update(['meta_value' => $accessTag->meta_value.";$tag"]);
             }else{
                WpUserMeta::create([
                    'user_id'=>$user->ID,
                    'meta_key'=>'access_tags',
                    'meta_value'=>$tag
                ]);
            }
    
            if ($keapTag!=null){
                $keapTag->update(['meta_value' => $keapTag->meta_value.";$tag"]);
            }else{
                WpUserMeta::create([
                    'user_id'=>$user->ID,
                    'meta_key'=>'keap_tags',
                    'meta_value'=>$tag
                ]);
            }
        }    
    }

    // What WordPress shows on its Admin Overview ("form submissions whose progress was not recorded").
    // Before, a form without a Keap tag ended here with a misleading "User not found" 404.
    return response()->json([
        'status' => ($progress['ok'] ?? false) ? 'success' : 'error',
        'message' => $progress['message'] ?? 'The progress refresh did not run',
        'topics_marked' => (int) ($progress['data']['progress_entries_updated'] ?? 0),
        // found = this form's topic is in the progress; topic_missing = the form sits on a topic page that
        // could not be matched (no such topic, or no lesson/course on it); not_a_topic_page = nothing to record.
        'topic' => (function () use ($dataEntry) {
            $url = (string) $dataEntry->source_url;
            if (\App\Services\CourseProgressService::topicNameFromUrl($url) === null) {
                return 'not_a_topic_page';
            }

            return app(\App\Services\CourseProgressService::class)->topicOfEntry($url)[2] !== null ? 'found' : 'topic_missing';
        })(),
        'entry_id' => (int) $dataEntry->id,
        'user_id' => (int) $dataEntry->created_by,
    ]);
});

Route::get('/next-course/', function (Request $request) {
    return [
        'code'=>200,
        'message'=>'Wrong method',
    ];
});

/*
| Public company JSON for WordPress shortcodes / integrations.
| Set FUSION_API_TOKEN in Laravel .env to require Authorization: Bearer <token>
*/
Route::prefix('v1')->middleware('fusion.api')->group(function () {
    Route::get('/schema-check', \App\Http\Controllers\Api\SchemaCheckController::class);
    Route::get('/domain-ssl', \App\Http\Controllers\Api\DomainSslController::class);
    Route::get('/companies', [CompanyPublicController::class, 'index']);
    Route::get('/companies/{company}', [CompanyPublicController::class, 'show']);
    Route::get('/companies/{company}/participation-charts', [ParticipationChartsController::class, 'show']);
    Route::get('/course-groups', [CourseGroupPublicController::class, 'index']);

    // 1-on-1 Alignment Capture — consumed by the [fusion_one_on_one_wizard] WordPress shortcode.
    Route::prefix('one-on-one')->group(function () {
        Route::get('/pairs', [OneOnOneController::class, 'pairsForUser']);
        Route::get('/leader-team', [OneOnOneController::class, 'leaderTeam']);
        Route::get('/meeting-dashboard', [OneOnOneController::class, 'meetingDashboard']);
        Route::post('/schedule-for-employee', [OneOnOneController::class, 'scheduleForEmployee']);
        Route::get('/{oneOnOne}/employee-scoring', [OneOnOneController::class, 'employeeScoring']);
        Route::get('/{oneOnOne}/conversations', [OneOnOneController::class, 'conversations']);
        Route::post('/{oneOnOne}/conversations', [OneOnOneController::class, 'scheduleConversation']);
        Route::post('/conversations/{conversation}/preparation', [OneOnOneController::class, 'submitPreparation']);
        Route::get('/conversations/{conversation}/wizard-draft', [OneOnOneController::class, 'getWizardDraft']);
        Route::post('/conversations/{conversation}/wizard-draft/step', [OneOnOneController::class, 'saveWizardStep']);
        Route::post('/conversations/{conversation}/wizard-draft/preparation', [OneOnOneController::class, 'saveWizardPreparation']);
        Route::post('/conversations/{conversation}/wizard-draft/conversation-notes', [OneOnOneController::class, 'saveWizardConversationNotes']);
        Route::get('/conversations/{conversation}/my-preparation', [OneOnOneController::class, 'myPreparation']);
        Route::get('/conversations/{conversation}/preparation-status', [OneOnOneController::class, 'preparationStatus']);
        Route::post('/conversations/{conversation}/reveal', [OneOnOneController::class, 'reveal']);
        Route::get('/conversations/{conversation}/brief', [OneOnOneController::class, 'brief']);
        Route::get('/conversations/{conversation}/brief-history', [OneOnOneController::class, 'briefHistory']);
        Route::get('/conversations/{conversation}/briefs/{brief}', [OneOnOneController::class, 'showBriefVersion'])->whereNumber('brief');
        Route::post('/conversations/{conversation}/generate-brief', [OneOnOneController::class, 'generateBrief']);
        Route::post('/conversations/{conversation}/generate-synthesis', [OneOnOneController::class, 'generateSynthesis']);
        Route::get('/conversations/{conversation}/synthesis', [OneOnOneController::class, 'synthesis']);
        Route::get('/conversations/{conversation}/synthesis-history', [OneOnOneController::class, 'synthesisHistory']);
        Route::get('/conversations/{conversation}/syntheses/{synthesis}', [OneOnOneController::class, 'showSynthesisVersion'])->whereNumber('synthesis');
        Route::get('/conversations/{conversation}/notes', [OneOnOneController::class, 'getNotes']);
        Route::post('/conversations/{conversation}/notes', [OneOnOneController::class, 'storeNote']);
        Route::get('/conversations/{conversation}/evidence', [OneOnOneController::class, 'evidence']);
        Route::get('/conversations/{conversation}/company-employees', [OneOnOneController::class, 'companyEmployees']);
        Route::get('/conversations/{conversation}/commitments', [OneOnOneController::class, 'getCommitments']);
        Route::post('/conversations/{conversation}/commitments', [OneOnOneController::class, 'storeCommitment']);
        Route::patch('/commitments/{commitment}', [OneOnOneController::class, 'updateCommitment']);
        Route::post('/commitments/{commitment}', [OneOnOneController::class, 'updateCommitment']);
        Route::post('/conversations/{conversation}/complete', [OneOnOneController::class, 'complete']);
        Route::post('/conversations/{conversation}/status', [OneOnOneController::class, 'updateConversationStatus']);
        Route::post('/conversations/{conversation}/delete', [OneOnOneController::class, 'deleteConversation']);
    });

    // ARP — consumed by the [fusion_arp_wizard] WordPress shortcode's picker gate.
    // Primary prefix: /arps (Laravel is system of record). /arp kept for backward compatibility.
    $registerArpRoutes = function (): void {
        Route::get('/leadable-companies', [ArpController::class, 'leadableCompanies']);
        Route::get('/readiness-summary-for-pair', [ArpController::class, 'readinessSummaryForPair']);
        Route::get('/list', [ArpController::class, 'index']);
        Route::post('/', [ArpController::class, 'store']);
        Route::get('/{arp}/plan', [ArpController::class, 'getPlan']);
        Route::get('/{arp}/foundation', [ArpController::class, 'getFoundation']);
        Route::post('/{arp}/foundation', [ArpController::class, 'saveFoundation']);
        Route::get('/{arp}/future-state', [ArpController::class, 'getFutureState']);
        Route::post('/{arp}/future-state', [ArpController::class, 'saveFutureState']);
        Route::get('/{arp}/learning', [ArpController::class, 'getLearning']);
        Route::post('/{arp}/learning', [ArpController::class, 'saveLearning']);
        Route::get('/{arp}/readiness-priorities', [ArpController::class, 'getReadinessPriorities']);
        Route::post('/{arp}/readiness-priorities', [ArpController::class, 'saveReadinessPriorities']);
        Route::get('/{arp}/kpis', [ArpController::class, 'getKpis']);
        Route::post('/{arp}/kpis', [ArpController::class, 'saveKpis']);
        Route::get('/{arp}/strategic-priorities', [ArpController::class, 'getStrategicPriorities']);
        Route::post('/{arp}/strategic-priorities', [ArpController::class, 'saveStrategicPriorities']);
        Route::get('/{arp}/readiness-review', [ArpController::class, 'getReadinessReview']);
        Route::post('/{arp}/readiness-review/generate', [ArpController::class, 'generateReadinessReview']);
        Route::patch('/{arp}/readiness-review/context', [ArpController::class, 'saveReadinessReviewContext']);
        Route::post('/{arp}/readiness-review/context', [ArpController::class, 'saveReadinessReviewContext']);
        Route::get('/{arp}/group-members', [ArpController::class, 'groupMembers']);
        Route::get('/{arp}/groups', [ArpController::class, 'companyGroups']);
        Route::get('/{arp}/versions', [ArpController::class, 'listVersions']);
        Route::get('/{arp}/versions/{version}', [ArpController::class, 'getVersion']);
        Route::post('/{arp}/archive-version', [ArpController::class, 'archiveVersion']);
        Route::post('/{arp}/publish', [ArpController::class, 'publish']);
        Route::post('/{arp}/unpublish', [ArpController::class, 'unpublish']);
        Route::get('/{arp}', [ArpController::class, 'show']);
    };
    Route::prefix('arps')->group($registerArpRoutes);
    Route::prefix('arp')->group($registerArpRoutes);

    // QBR — consumed by the [fusion_qbr_wizard] WordPress shortcode's picker gate.
    // Primary prefix: /qbrs. /qbr kept for consistency with ARP's dual-prefix pattern.
    $registerQbrRoutes = function (): void {
        Route::get('/leadable-companies', [QbrController::class, 'leadableCompanies']);
        Route::get('/readiness-summary-for-pair', [QbrController::class, 'readinessSummaryForPair']);
        Route::get('/list', [QbrController::class, 'index']);
        Route::post('/', [QbrController::class, 'store']);
        Route::post('/{qbr}/evidence/generate', [QbrController::class, 'generateEvidence']);
        Route::get('/{qbr}/evidence', [QbrController::class, 'getEvidence']);
        Route::get('/{qbr}/kpis', [QbrController::class, 'getKpis']);
        Route::post('/{qbr}/kpis', [QbrController::class, 'saveKpis']);
        Route::get('/{qbr}/assessment', [QbrController::class, 'getAssessment']);
        Route::post('/{qbr}/assessment/generate', [QbrController::class, 'generateAssessment']);
        Route::patch('/{qbr}/assessment/context', [QbrController::class, 'saveLeadershipContext']);
        Route::post('/{qbr}/assessment/context', [QbrController::class, 'saveLeadershipContext']);
        Route::patch('/{qbr}/discussion-notes', [QbrController::class, 'saveDiscussionNotes']);
        Route::post('/{qbr}/discussion-notes', [QbrController::class, 'saveDiscussionNotes']);
        Route::get('/{qbr}/decisions', [QbrController::class, 'getDecisions']);
        Route::post('/{qbr}/decisions', [QbrController::class, 'saveDecisions']);
        Route::get('/{qbr}/members', [QbrController::class, 'groupMembers']);
        Route::get('/{qbr}/arp-objectives', [QbrController::class, 'arpObjectives']);
        Route::get('/{qbr}/commitments', [QbrController::class, 'getCommitments']);
        Route::post('/{qbr}/commitments', [QbrController::class, 'saveCommitments']);
        Route::get('/{qbr}/synthesis', [QbrController::class, 'getSynthesis']);
        Route::post('/{qbr}/synthesis/generate', [QbrController::class, 'generateSynthesis']);
        Route::post('/{qbr}/publish', [QbrController::class, 'publish']);
        Route::post('/{qbr}/archive', [QbrController::class, 'archive']);
        Route::get('/{qbr}', [QbrController::class, 'show']);
    };
    Route::prefix('qbrs')->group($registerQbrRoutes);
    Route::prefix('qbr')->group($registerQbrRoutes);

    $registerIrrRoutes = function () {
        Route::get('/picker-dashboard', [IrrController::class, 'pickerDashboard']);
        Route::get('/readiness-summary-for-employee', [IrrController::class, 'readinessSummaryForEmployee']);
        Route::post('/', [IrrController::class, 'store']);
        Route::post('/{irr}/evidence/generate', [IrrController::class, 'generateEvidence']);
        Route::get('/{irr}/evidence', [IrrController::class, 'getEvidence']);
        Route::post('/{irr}/assessment/generate', [IrrController::class, 'generateAssessment']);
        Route::get('/{irr}/assessment', [IrrController::class, 'getAssessment']);
        Route::get('/{irr}/conversation-agreement', [IrrController::class, 'getConversationAgreement']);
        Route::post('/{irr}/conversation-agreement', [IrrController::class, 'saveConversationAgreement']);
        Route::post('/{irr}/synthesis/generate', [IrrController::class, 'generateSynthesis']);
        Route::get('/{irr}/synthesis', [IrrController::class, 'getSynthesis']);
        Route::post('/{irr}/publish', [IrrController::class, 'publish']);
        Route::get('/{irr}/commitments', [IrrController::class, 'getCommitments']);
        Route::post('/{irr}/commitments', [IrrController::class, 'saveCommitments']);
        Route::get('/{irr}', [IrrController::class, 'show']);
    };
    Route::prefix('irrs')->group($registerIrrRoutes);
    Route::prefix('irr')->group($registerIrrRoutes);
    Route::prefix('360-reviews')->group($registerIrrRoutes);

    // ARR — consumed by the [fusion_arr_wizard] WordPress shortcode's picker gate.
    // Primary prefix: /arrs. /arr kept for consistency with ARP's dual-prefix pattern.
    $registerArrRoutes = function (): void {
        Route::get('/leadable-groups', [ArrController::class, 'leadableGroups']);
        Route::get('/executive-summary-for-pair', [ArrController::class, 'executiveSummaryForPair']);
        Route::get('/list', [ArrController::class, 'index']);
        Route::post('/', [ArrController::class, 'store']);
        Route::get('/{arr}/group-members', [ArrController::class, 'groupMembers']);
        Route::post('/{arr}/evidence/generate', [ArrController::class, 'generateEvidence']);
        Route::get('/{arr}/evidence', [ArrController::class, 'getEvidence']);
        Route::get('/{arr}/dashboard', [ArrController::class, 'getDashboard']);
        Route::post('/{arr}/assessment/generate', [ArrController::class, 'generateAssessment']);
        Route::get('/{arr}/assessment', [ArrController::class, 'getAssessment']);
        Route::post('/{arr}/assessment/agreement', [ArrController::class, 'saveAgreement']);
        Route::post('/{arr}/assessment/context', [ArrController::class, 'saveContext']);
        Route::get('/{arr}/reflection', [ArrController::class, 'getReflection']);
        Route::post('/{arr}/reflection', [ArrController::class, 'saveReflection']);
        Route::get('/{arr}/recommendations', [ArrController::class, 'getRecommendations']);
        Route::post('/{arr}/recommendations', [ArrController::class, 'saveRecommendations']);
        Route::post('/{arr}/synthesis/generate', [ArrController::class, 'generateSynthesis']);
        Route::get('/{arr}/synthesis', [ArrController::class, 'getSynthesis']);
        Route::post('/{arr}/publish', [ArrController::class, 'publish']);
        Route::post('/{arr}/archive', [ArrController::class, 'archive']);
        Route::get('/{arr}', [ArrController::class, 'show']);
    };
    Route::prefix('arrs')->group($registerArrRoutes);
    Route::prefix('arr')->group($registerArrRoutes);
});

