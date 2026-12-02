<?php

namespace App\Http\Controllers;

use App\Jobs\ReportPipeline\ReportNotifyAdminViaEmail;
use App\Models\DmConversationParticipant;
use App\Models\DmMessage;
use App\Models\Group;
use App\Models\Profile;
use App\Models\Report;
use App\Models\Status;
use App\Services\WebUiUrls;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReportController extends Controller
{
    protected $profile;

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function showForm(Request $request): RedirectResponse
    {
        $type = (string) $request->query('type', '');
        $id = (string) $request->query('id', '');

        if (! ctype_digit($id)) {
            return redirect('/');
        }

        $url = match ($type) {
            'post', 'comment' => WebUiUrls::postById($id),
            'user' => WebUiUrls::profileById($id),
            'group' => '/groups/'.$id,
            default => null,
        };

        if (! $url) {
            return redirect('/');
        }

        return redirect($type === 'group' ? $url : $url.'?report=1');
    }

    public function formStore(Request $request): JsonResponse|RedirectResponse
    {
        $this->validate($request, [
            'report' => 'required|alpha_dash',
            'type' => 'required|alpha_dash',
            'id' => 'required|integer|min:1',
            'msg' => 'nullable|string|max:150',
        ]);

        $profile = $request->user()->profile;
        $reportType = $request->input('report');
        $object_id = $request->input('id');
        $object_type = $request->input('type');
        $msg = $request->input('msg');
        $object = null;
        $types = [
            // original 3
            'spam',
            'sensitive',
            'abusive',

            // new
            'underage',
            'copyright',
            'impersonation',
            'scam',
            'terrorism',
        ];

        if (! in_array($reportType, $types)) {
            if ($request->wantsJson()) {
                return abort(400, 'Invalid report type');
            }

            return redirect('/timeline')->with('error', 'Invalid report type');
        }

        $rpid = null;

        switch ($object_type) {
            case 'post':
            case 'comment':
                $object = Status::find($object_id);

                // Direct messages are reported from the thread view as a
                // post. They are no longer statuses, so look there next.
                if (! $object) {
                    $object = DmMessage::findOrFail($object_id);

                    $isParticipant = DmConversationParticipant::where('conversation_id', $object->conversation_id)
                        ->where('profile_id', $profile->id)
                        ->exists();

                    abort_if(! $isParticipant, 404);

                    $object_type = DmMessage::class;
                } else {
                    $object_type = Status::class;
                }

                $exists = Report::whereUserId(Auth::id())
                    ->whereObjectId($object->id)
                    ->whereObjectType($object_type)
                    ->count();

                $rpid = $object->profile_id;
                break;

            case 'user':
                $object = Profile::findOrFail($object_id);
                $object_type = Profile::class;
                $exists = Report::whereUserId(Auth::id())
                    ->whereObjectId($object->id)
                    ->whereObjectType(Profile::class)
                    ->count();
                $rpid = $object->id;
                break;

            case 'group':
                $object = Group::findOrFail($object_id);
                $object_type = Group::class;
                $exists = Report::whereUserId(Auth::id())
                    ->whereObjectId($object->id)
                    ->whereObjectType(Group::class)
                    ->count();
                $rpid = $object->profile_id;
                break;

            default:
                if ($request->wantsJson()) {
                    return abort(400, 'Invalid report type');
                }

                return redirect('/timeline')->with('error', 'Invalid report type');
        }

        if ($exists !== 0) {
            if ($request->wantsJson()) {
                return response()->json(200);
            }

            return redirect('/timeline')->with('error', 'You have already reported this!');
        }

        if ($object->profile_id == $profile->id) {
            if ($request->wantsJson()) {
                return response()->json(200);
            }

            return redirect('/timeline')->with('error', 'You cannot report your own content!');
        }

        $report = new Report;
        $report->profile_id = $profile->id;
        $report->user_id = Auth::id();
        $report->object_id = $object->id;
        $report->object_type = $object_type;
        $report->reported_profile_id = $rpid;
        $report->type = $request->input('report');
        $report->message = e($request->input('msg'));
        $report->save();

        if (config('instance.reports.email.enabled')) {
            ReportNotifyAdminViaEmail::dispatch($report)->onQueue('default');
        }

        if ($request->wantsJson()) {
            return response()->json(200);
        }

        return redirect('/timeline')->with('status', 'Report successfully sent!');
    }
}
