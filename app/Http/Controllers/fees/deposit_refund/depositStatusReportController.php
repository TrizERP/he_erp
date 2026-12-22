<?php

namespace App\Http\Controllers\fees\deposit_refund;

use App\Http\Controllers\Controller;
use App\Models\fees\deposit_refund\depositRefundModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use function App\Helpers\is_mobile;

class depositStatusReportController extends Controller
{
    public function index(Request $request)
    {
        $type = $request->input('type');
        $res['status_code'] = 1;
        $res['message'] = 'Success';
        return is_mobile($type, "fees/deposit_refund/reports/deposit_status_report", $res, "view");
    }

    public function show(Request $request)
    {
        $type             = $request->input('type');
        $sub_institute_id = (int)$request->session()->get('sub_institute_id');
        $grade            = $request->input('grade');
        $standard         = $request->input('standard');
        $division         = $request->input('division');
        $admission_year   = $request->input('admission_year');
        $deposit_status   = $request->input('deposit_status');

        // ── 1. ERP students (fees_collect) ──────────────────────────────────
        $erpQuery = DB::table('fees_collect as fc')
            ->join('tblstudent as s', 's.id', '=', 'fc.student_id')
            ->join('tblstudent_enrollment as se', function ($join) {
                $join->on('se.student_id', '=', 'fc.student_id')
                    ->whereRaw('se.standard_id = fc.standard_id')
                    ->whereRaw('se.syear = fc.syear');
            })
            ->join('academic_section as ac', 'ac.id', '=', 'se.grade_id')
            ->join('standard as st', 'st.id', '=', 'se.standard_id')
            ->join('division as dv', 'dv.id', '=', 'se.section_id')
            ->selectRaw("
                s.id          AS student_id,
                NULL          AS legacy_student_id,
                s.admission_year,
                s.enrollment_no,
                CONCAT_WS(' ', s.last_name, s.first_name, s.middle_name) AS student_name,
                ac.title      AS grade,
                st.name       AS standard_name,
                dv.name       AS division_name,
                s.student_mobile,
                s.mobile      AS father_mobile,
                fc.deposit    AS deposit_amt,
                fc.receipt_no,
                st.sort_order AS sort_order,
                dv.id         AS div_id
            ")
            ->where('fc.sub_institute_id', $sub_institute_id)
            ->where('fc.is_deleted', 'N')
            ->where('fc.deposit', '>', 0);

        if (!empty($grade))    $erpQuery->where('se.grade_id', $grade);
        if (!empty($standard)) $erpQuery->where('se.standard_id', $standard);
        if (!empty($division)) $erpQuery->where('se.section_id', $division);
        if (!empty($admission_year)) $erpQuery->where('s.admission_year', $admission_year);

        $erpRows = $erpQuery->distinct()->get();

        // ── 2. Legacy students (deposite_lagacy_students) ───────────────────
        // Only show legacy students who are NOT already in ERP fees_collect
        $erpEnrollments = $erpRows->pluck('enrollment_no')->unique()->toArray();

        $legacyQuery = DB::table('deposite_lagacy_students as ls')
            ->leftJoin('tblstudent as s', 's.enrollment_no', '=', 'ls.enrollment_no')
            ->selectRaw("
                s.id          AS student_id,
                ls.id         AS legacy_student_id,
                ls.admission_year,
                ls.enrollment_no,
                ls.student_name,
                ''            AS grade,
                ls.semester   AS standard_name,
                ''            AS division_name,
                COALESCE(s.student_mobile, '') AS student_mobile,
                COALESCE(s.mobile, '')         AS father_mobile,
                ls.security_deposit AS deposit_amt,
                ls.reciept_no AS receipt_no,
                0             AS sort_order,
                0             AS div_id
            ")
            ->where('ls.security_deposit', '>', 0);

        if (!empty($admission_year)) $legacyQuery->where('ls.admission_year', $admission_year);
        // Exclude enrollments already covered by ERP
        if (!empty($erpEnrollments)) {
            $legacyQuery->whereNotIn('ls.enrollment_no', $erpEnrollments);
        }
        // No grade/std/div filter for legacy (no such columns)
        // But if grade/std/div filter is active, skip legacy (can't match)
        $includeLegacy = empty($grade) && empty($standard) && empty($division);

        $legacyRows = $includeLegacy ? $legacyQuery->get() : collect();

        // ── 3. Collect all student IDs for refund lookup ─────────────────────
        $erpStudentIds    = $erpRows->pluck('student_id')->unique()->filter()->toArray();
        $legacyStudentIds = $legacyRows->pluck('legacy_student_id')->unique()->filter()->toArray();

        $paidRefundsErp = DB::table('deposit_refund')
            ->whereIn('student_id', $erpStudentIds)
            ->whereNull('legacy_student_id')
            ->where('status', depositRefundModel::STATUS_PAID)
            ->where('sub_institute_id', $sub_institute_id)
            ->select('student_id', 'final_refund_amount', 'paid_date', 'voucher_no', 'request_no')
            ->get()->groupBy('student_id');

        $pendingRefundsErp = DB::table('deposit_refund')
            ->whereIn('student_id', $erpStudentIds)
            ->whereNull('legacy_student_id')
            ->whereNotIn('status', [depositRefundModel::STATUS_PAID])
            ->where('sub_institute_id', $sub_institute_id)
            ->select('student_id', 'request_no', 'status')
            ->get()->groupBy('student_id');

        $paidRefundsLegacy = DB::table('deposit_refund')
            ->whereIn('legacy_student_id', $legacyStudentIds)
            ->where('status', depositRefundModel::STATUS_PAID)
            ->where('sub_institute_id', $sub_institute_id)
            ->select('legacy_student_id', 'final_refund_amount', 'paid_date', 'voucher_no', 'request_no')
            ->get()->groupBy('legacy_student_id');

        $pendingRefundsLegacy = DB::table('deposit_refund')
            ->whereIn('legacy_student_id', $legacyStudentIds)
            ->whereNotIn('status', [depositRefundModel::STATUS_PAID])
            ->where('sub_institute_id', $sub_institute_id)
            ->select('legacy_student_id', 'request_no', 'status')
            ->get()->groupBy('legacy_student_id');

        // ── 4. Build report rows ─────────────────────────────────────────────
        $reportRows = [];

        $processRow = function ($row, $isLegacy) use (
            $deposit_status, $paidRefundsErp, $pendingRefundsErp,
            $paidRefundsLegacy, $pendingRefundsLegacy
        ) {
            $depositAmt = (float)$row->deposit_amt;

            if ($isLegacy) {
                $lid     = $row->legacy_student_id;
                $paid    = $paidRefundsLegacy->get($lid);
                $pending = $pendingRefundsLegacy->get($lid);
            } else {
                $sid     = $row->student_id;
                $paid    = $paidRefundsErp->get($sid);
                $pending = $pendingRefundsErp->get($sid);
            }

            $paidAmt  = $paid ? $paid->sum('final_refund_amount') : 0;
            $paidDate = $paid ? $paid->pluck('paid_date')->filter()->implode(', ') : '';

            $receiptRefNo = '';
            if ($paid && $paid->isNotEmpty()) {
                $receiptRefNo = $paid->pluck('voucher_no')->filter()->implode(', ');
            }
            if ($pending && $pending->isNotEmpty()) {
                $pendingNos = $pending->pluck('request_no')->filter()->implode(', ');
                $receiptRefNo .= ($receiptRefNo ? ' | ' : '') . 'REQ: ' . $pendingNos;
            }
            if (empty($receiptRefNo)) {
                $receiptRefNo = $row->receipt_no ?? '';
            }

            $unpaidAmt = max($depositAmt - $paidAmt, 0);

            if ($deposit_status === 'paid'   && $paidAmt  <= 0) return null;
            if ($deposit_status === 'unpaid' && $unpaidAmt <= 0) return null;

            return [
                'source'           => $isLegacy ? 'Legacy' : 'ERP',
                'admission_year'   => $row->admission_year,
                'enrollment_no'    => $row->enrollment_no,
                'student_name'     => $row->student_name,
                'grade'            => $row->grade,
                'standard_name'    => $row->standard_name,
                'division_name'    => $row->division_name,
                'student_mobile'   => $row->student_mobile,
                'father_mobile'    => $row->father_mobile,
                'deposit_amt'      => $depositAmt,
                'paid_deposit_amt' => $paidAmt,
                'paid_date'        => $paidDate,
                'unpaid_amt'       => $unpaidAmt,
                'receipt_ref_no'   => $receiptRefNo,
            ];
        };

        foreach ($erpRows as $row) {
            $r = $processRow($row, false);
            if ($r) $reportRows[] = $r;
        }
        foreach ($legacyRows as $row) {
            $r = $processRow($row, true);
            if ($r) $reportRows[] = $r;
        }

        $res['status_code']    = 1;
        $res['message']        = 'Success';
        $res['rows']           = $reportRows;
        $res['deposit_status'] = $deposit_status;
        $res['admission_year'] = $admission_year;

        return is_mobile($type, "fees/deposit_refund/reports/deposit_status_report", $res, "view");
    }
}
