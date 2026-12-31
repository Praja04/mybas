<?php

namespace App\Http\Controllers\MtcSipil;

use App\Http\Controllers\Controller;
use App\Services\EngineeringMtcSipilService;
use App\User;
use Illuminate\Http\Client\Response as HttpClientResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class MtcSipilController extends Controller
{
    /** @var EngineeringMtcSipilService */
    private $api;

    public function __construct(EngineeringMtcSipilService $api)
    {
        $this->api = $api;
    }

    private function resolveDeptContext(?string $rawDept = null): array
    {
        if ($rawDept !== null && trim($rawDept) !== '') {
            $clean = strtolower(trim($rawDept));
            if (in_array($clean, ['ga', 'hrga', 'hr', 'hrd', 'general affairs', 'general affair'], true)) {
                return [
                    'source_app' => 'ga',
                    'dept'       => 'ga',
                    'label'      => 'GA',
                    'aliases'    => ['ga', 'hrga', 'hr', 'hrd', 'general affairs', 'general affair'],
                ];
            }

            return [
                'source_app' => Str::slug($clean, '_'),
                'dept'       => $clean,
                'label'      => Str::title($clean),
                'aliases'    => [$clean],
            ];
        }

        return [
            'source_app' => 'ga',
            'dept'       => 'ga',
            'label'      => 'GA',
            'aliases'    => ['ga', 'hrga', 'hr', 'hrd', 'general affairs', 'general affair'],
        ];
    }

    private function jsonApiResponse(array $res, int $defaultStatus = 200)
    {
        $httpStatus = (int) ($res['http_status'] ?? $defaultStatus);
        unset($res['http_status']);

        if (empty($res['status']) && $httpStatus >= 200 && $httpStatus < 300) {
            $httpStatus = 422;
        }

        return response()->json($res, $httpStatus);
    }

    private function userHasPermission($user, string $codename): bool
    {
        if (!$user || !method_exists($user, 'getAllPermissionCodenames')) {
            return false;
        }

        return in_array($codename, $user->getAllPermissionCodenames(), true);
    }

    private function isSipilAdmin(): bool
    {
        $user = Auth::user();
        if (!$user) {
            return false;
        }

        return ((int) $user->auth_group_id === 1) || $this->userHasPermission($user, 'super-admin');
    }

    private function getLocalApproversByPermission(string $permissionCodename)
    {
        $users = User::with('department')
            ->where(function ($q) {
                $q->where('status', '!=', '0')->orWhereNull('status');
            })
            ->where(function ($q) use ($permissionCodename) {
                $q->whereHas('group.permissions', function ($p) use ($permissionCodename) {
                    $p->where('codename', $permissionCodename);
                })->orWhereHas('directPermissions', function ($p) use ($permissionCodename) {
                    $p->where('codename', $permissionCodename);
                });
            })
            ->orderBy('name')
            ->orderBy('username')
            ->get(['id', 'username', 'name', 'dept_id']);

        return $users->map(function ($u) {
            return [
                'id'           => $u->id,
                'username'     => $u->username,
                'nama_lengkap' => $u->name ?: $u->username,
                'jabatan'      => null,
                'departemen'   => $u->department ? $u->department->name : 'GA',
            ];
        })->values();
    }

    // ==================== INDEX REDIRECT ====================

    public function index()
    {
        $user = Auth::user();

        if ($this->userHasPermission($user, 'mtc_sipil_form')) {
            return redirect()->route('mtc.sipil.form.index');
        }
        if ($this->userHasPermission($user, 'mtc_sipil_data')) {
            return redirect()->route('mtc.sipil.data.index');
        }
        if ($this->userHasPermission($user, 'mtc_sipil_approval')) {
            return redirect()->route('mtc.sipil.approval.index');
        }
        if ($this->userHasPermission($user, 'mtc_sipil_agenda')) {
            return redirect()->route('mtc.sipil.agenda.index');
        }

        abort(403, 'Anda tidak memiliki hak akses ke modul MTC Sipil.');
    }

    // ==================== FORM ====================

    public function formIndex()
    {
        $ctx = $this->resolveDeptContext();
        return view('mtc-sipil.form', [
            'deptLabel' => $ctx['label'],
            'sourceApp' => $ctx['source_app'],
        ]);
    }

    // ==================== AGENDA ====================

    public function agendaIndex()
    {
        $ctx = $this->resolveDeptContext();
        return view('mtc-sipil.agenda', [
            'deptLabel' => $ctx['label'],
            'sourceApp' => $ctx['source_app'],
        ]);
    }

    public function agendaData(Request $request)
    {
        $ctx = $this->resolveDeptContext();
        $params = array_filter([
            'dept'   => $ctx['dept'],
            'tahun'  => $request->query('tahun', now()->year),
            'bulan'  => $request->query('bulan', 'all'),
            'search' => $request->query('search'),
        ], function ($v) {
            return $v !== null && $v !== '';
        });

        $res = $this->api->getAgenda($params);
        return $this->jsonApiResponse($res);
    }

    public function getConfig()
    {
        $ctx = $this->resolveDeptContext();
        $res = $this->api->getConfig($ctx['dept']);

        if (!empty($res['status']) && isset($res['data'])) {
            $res['data']['approvers'] = [
                'staff'      => $this->getLocalApproversByPermission('mtc_sipil_approval_staff'),
                'supervisor' => $this->getLocalApproversByPermission('mtc_sipil_approval_supervisor'),
            ];
            $res['data']['dept_context'] = $ctx;
        }

        return $this->jsonApiResponse($res);
    }

    public function apiApprovers(Request $request)
    {
        $expectedKey = (string) config('services.engineering.api_key', '');
        if ($expectedKey !== '') {
            $provided = (string) $request->header('X-API-KEY', '');
            if (!hash_equals($expectedKey, $provided)) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Unauthorized: API key tidak valid.',
                ], 401);
            }
        }

        return response()->json([
            'status' => true,
            'data'   => [
                'staff'      => $this->getLocalApproversByPermission('mtc_sipil_approval_staff'),
                'supervisor' => $this->getLocalApproversByPermission('mtc_sipil_approval_supervisor'),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'tanggal'                   => ['required', 'date'],
            'waktu_mulai'               => ['required', 'string', 'max:20'],
            'waktu_selesai'             => ['nullable', 'string', 'max:20'],
            'area'                      => ['required', 'string', 'max:255'],
            'lokasi'                    => ['nullable', 'string', 'max:255'],
            'departemen'                => ['required', 'string', 'max:100'],
            'catatan'                   => ['nullable', 'string'],
            'checklists'                => ['required', 'array', 'min:1'],
            'checklists.*.checklist_id' => ['nullable', 'integer'],
            'checklists.*.field_key'    => ['nullable', 'string', 'max:100'],
            'checklists.*.status'       => ['required', 'in:ok,ng,1,0,true,false,OK,NG'],
            'checklists.*.keterangan'   => ['nullable', 'string'],
            'staff_id'                  => ['required', 'exists:users,id'],
            'supervisor_id'             => ['required', 'exists:users,id'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $ctx = $this->resolveDeptContext();
        $user = Auth::user();
        $staffUser = User::find($request->input('staff_id'));
        $spvUser = User::find($request->input('supervisor_id'));

        $payload = [
            'tanggal'            => $request->input('tanggal'),
            'waktu_mulai'        => $request->input('waktu_mulai'),
            'waktu_selesai'      => $request->input('waktu_selesai'),
            'area'               => $request->input('area'),
            'lokasi'             => $request->input('lokasi'),
            'departemen'         => $request->input('departemen'),
            'catatan'            => $request->input('catatan'),
            'checklists'         => $request->input('checklists'),
            'source_app'         => $ctx['source_app'],
            'submitted_by_id'    => $user->id,
            'submitted_by_name'  => $user->name ?: $user->username,
            'external_approvers' => [
                [
                    'level'         => 2,
                    'role'          => 'staff',
                    'approver_id'   => $staffUser->id,
                    'approver_name' => $staffUser->name ?: $staffUser->username,
                ],
                [
                    'level'         => 3,
                    'role'          => 'supervisor',
                    'approver_id'   => $spvUser->id,
                    'approver_name' => $spvUser->name ?: $spvUser->username,
                ],
            ],
        ];

        $res = $this->api->store($payload);

        return $this->jsonApiResponse($res, 201);
    }

    // ==================== DATA & CRUD ====================

    public function dataIndex()
    {
        $ctx = $this->resolveDeptContext();
        $user = Auth::user();
        $canEditDelete = $this->userHasPermission($user, 'mtc_sipil_data_plus') || $this->isSipilAdmin();

        return view('mtc-sipil.data', [
            'deptLabel'     => $ctx['label'],
            'sourceApp'     => $ctx['source_app'],
            'canEditDelete' => $canEditDelete,
        ]);
    }

    public function getData(Request $request)
    {
        $ctx = $this->resolveDeptContext();
        $filters = array_filter([
            'source_app' => $ctx['source_app'],
            'dept'       => $ctx['dept'],
            'jenis_mtc'  => $request->query('jenis_mtc'),
            'start_date' => $request->query('start_date'),
            'end_date'   => $request->query('end_date'),
            'area'       => $request->query('area'),
            'status'     => $request->query('status'),
            'search'     => $request->query('search'),
            'start'      => $request->query('start', 0),
            'length'     => $request->query('length', 20),
        ], function ($v) {
            return $v !== null && $v !== '';
        });

        $res = $this->api->getData($filters);
        return $this->jsonApiResponse($res);
    }

    public function detail($id)
    {
        $res = $this->api->getDetail((int) $id);
        return $this->jsonApiResponse($res);
    }

    public function update(Request $request, $id)
    {
        $ctx = $this->resolveDeptContext();
        $payload = $request->only([
            'tanggal',
            'waktu_mulai',
            'waktu_selesai',
            'area',
            'lokasi',
            'departemen',
            'catatan',
            'checklists',
        ]);
        $user = Auth::user();
        $payload['source_app'] = $ctx['source_app'];
        $payload['allow_edit_approved'] = $this->userHasPermission($user, 'mtc_sipil_data_plus') || $this->isSipilAdmin();

        $res = $this->api->update((int) $id, $payload);
        return $this->jsonApiResponse($res);
    }

    public function destroy($id)
    {
        $ctx = $this->resolveDeptContext();
        $res = $this->api->delete((int) $id, $ctx['source_app']);
        return $this->jsonApiResponse($res);
    }

    public function tracking($id)
    {
        $res = $this->api->getTracking((int) $id);
        return $this->jsonApiResponse($res);
    }

    public function downloadPdf($id)
    {
        $result = $this->api->downloadPdf((int) $id);

        if (!$result instanceof HttpClientResponse) {
            return $this->jsonApiResponse($result, 502);
        }

        if (!$result->successful()) {
            $json = $result->json();
            return response()->json([
                'status'  => false,
                'message' => $json['message'] ?? 'Gagal mengunduh PDF laporan dari server Engineering.',
            ], $result->status());
        }

        $disposition = $result->header('Content-Disposition') ?: 'attachment; filename="Laporan_Sipil_User_' . $id . '.pdf"';

        return response($result->body(), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => $disposition,
        ]);
    }

    // ==================== APPROVAL ====================

    public function approvalIndex()
    {
        $ctx = $this->resolveDeptContext();
        return view('mtc-sipil.approval', [
            'deptLabel' => $ctx['label'],
            'sourceApp' => $ctx['source_app'],
        ]);
    }

    public function approvalData(Request $request)
    {
        $ctx = $this->resolveDeptContext();
        $isAdmin = $this->isSipilAdmin();
        $params = [
            'source_app' => $ctx['source_app'],
            'status'     => $request->query('status', 'pending'),
            'is_admin'   => $isAdmin ? 1 : 0,
        ];

        if ($isAdmin) {
            if ($request->filled('approver_id')) {
                $params['approver_id'] = (int) $request->query('approver_id');
            }
        } else {
            $params['approver_id'] = Auth::id();
        }

        $res = $this->api->getApprovals($params);
        return $this->jsonApiResponse($res);
    }

    public function approve(Request $request, $id)
    {
        $ctx = $this->resolveDeptContext();
        $user = Auth::user();
        $res = $this->api->approve((int) $id, [
            'source_app'    => $ctx['source_app'],
            'approver_id'   => $user->id,
            'approver_name' => $user->name ?: $user->username,
            'is_admin'      => $this->isSipilAdmin(),
        ]);

        return $this->jsonApiResponse($res);
    }

    public function reject(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'catatan' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Catatan penolakan wajib diisi.',
            ], 422);
        }

        $ctx = $this->resolveDeptContext();
        $user = Auth::user();
        $res = $this->api->reject((int) $id, [
            'source_app'    => $ctx['source_app'],
            'approver_id'   => $user->id,
            'approver_name' => $user->name ?: $user->username,
            'catatan'       => $request->input('catatan'),
            'is_admin'      => $this->isSipilAdmin(),
        ]);

        return $this->jsonApiResponse($res);
    }

    public function massApprove(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ids'   => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Pilih minimal 1 data approval.',
            ], 422);
        }

        $ctx = $this->resolveDeptContext();
        $user = Auth::user();
        $res = $this->api->massApprove([
            'source_app'    => $ctx['source_app'],
            'approver_id'   => $user->id,
            'approver_name' => $user->name ?: $user->username,
            'ids'           => $request->input('ids'),
            'is_admin'      => $this->isSipilAdmin(),
        ]);

        return $this->jsonApiResponse($res);
    }

    public function massReject(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ids'     => ['required', 'array', 'min:1'],
            'ids.*'   => ['integer'],
            'catatan' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $ctx = $this->resolveDeptContext();
        $user = Auth::user();
        $res = $this->api->massReject([
            'source_app'    => $ctx['source_app'],
            'approver_id'   => $user->id,
            'approver_name' => $user->name ?: $user->username,
            'ids'           => $request->input('ids'),
            'catatan'       => $request->input('catatan'),
            'is_admin'      => $this->isSipilAdmin(),
        ]);

        return $this->jsonApiResponse($res);
    }
}
