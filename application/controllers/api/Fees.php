<?php defined('BASEPATH') or exit('No direct script access allowed');
require_once APPPATH . 'core/Api_Controller.php';

/**
 * GET  /api/fees/summary?student_id=         student/parent: own; staff needs perm invoice (view)
 * GET  /api/fees/history?student_id=
 * GET  /api/fees/due_report?class_id=&section_id=     perm due_invoice / fees_reports (view)
 * GET  /api/fees/methods
 * GET  /api/fees/accounts                             perm collect_fees (add)
 * POST /api/fees/collect  {student_id, allocation_id, type_id, amount, discount, fine, pay_via, date, remarks, account_id}   perm collect_fees (add)
 */
class Fees extends Api_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('fees_model');
    }

    private function assert_student_access($sid)
    {
        if ($this->is_staff()) {
            if (!$this->can('invoice', 'is_view') && !$this->can('collect_fees', 'is_view')) {
                $this->fail('You do not have permission to perform this action', 403);
            }
        } elseif (!in_array($sid, $this->my_student_ids())) {
            $this->fail('Student not found', 404);
        }
    }

    public function summary()
    {
        $sid = $this->resolve_student_id();
        if (!$sid) {
            $this->fail('student_id is required', 422);
        }
        $this->assert_student_access($sid);
        $lines = $this->fees_model->getInvoiceDetails($sid);
        $out = array();
        foreach ($lines as $l) {
            $b = $this->fees_model->getBalance($l['allocation_id'], $l['fee_type_id']);
            $paid = $this->db->select('IFNULL(SUM(amount),0) a, IFNULL(SUM(discount),0) d, IFNULL(SUM(fine),0) f', false)
                ->get_where('fee_payment_history', array('allocation_id' => $l['allocation_id'], 'type_id' => $l['fee_type_id']))->row_array();
            $fineDue = 0;
            if ($this->is_staff() && $b['balance'] > 0) {
                $fineDue = abs($this->fees_model->feeFineCalculation($l['allocation_id'], $l['fee_type_id']) - $b['fine']);
            }
            $status = $paid['a'] == 0 && $paid['d'] == 0 ? 'unpaid' : ($b['balance'] <= 0 ? 'paid' : 'partly');
            $out[] = array(
                'allocation_id' => (int) $l['allocation_id'], 'type_id' => (int) $l['fee_type_id'], 'name' => $l['name'],
                'amount' => (float) $l['amount'], 'due_date' => $l['due_date'], 'paid' => (float) $paid['a'],
                'discount' => (float) $paid['d'], 'fine_paid' => (float) $paid['f'], 'balance' => (float) $b['balance'],
                'fine_due' => (float) $fineDue, 'status' => $status,
            );
        }
        $d = $this->application_model->getStudentDetails($sid);
        $this->ok(array('student_id' => (int) $sid, 'student_name' => trim($d['first_name'] . ' ' . $d['last_name']),
            'totals' => $this->fee_totals($sid), 'items' => $out));
    }

    public function history()
    {
        $sid = $this->resolve_student_id();
        if (!$sid) {
            $this->fail('student_id is required', 422);
        }
        $this->assert_student_access($sid);
        $rows = $this->db->select('h.id,h.amount,h.discount,h.fine,h.date,h.remarks,ft.name as fee_name,pt.name as method,st.name as collected_by')
            ->from('fee_payment_history h')->join('fee_allocation fa', 'fa.id = h.allocation_id')
            ->join('fees_type ft', 'ft.id = h.type_id', 'left')->join('payment_types pt', 'pt.id = h.pay_via', 'left')
            ->join('staff st', 'st.id = h.collect_by', 'left')
            ->where(array('fa.student_id' => $sid, 'fa.session_id' => get_session_id()))->order_by('h.id', 'desc')->get()->result_array();
        $this->ok($rows);
    }

    public function methods()
    {
        $this->db->select('id,name')->from('payment_types');
        if ($this->branch_id) {
            $this->db->where('branch_id', $this->branch_id);
        }
        $this->ok($this->db->get()->result_array());
    }

    public function accounts()
    {
        $this->require_staff();
        $this->require_perm('collect_fees', 'is_add');
        $this->db->select('id,name,number,balance')->from('accounts');
        if ($this->branch_id) {
            $this->db->where('branch_id', $this->branch_id);
        }
        $this->ok($this->db->get()->result_array());
    }

    public function due_report()
    {
        $this->require_staff();
        if (!$this->can('due_invoice', 'is_view') && !$this->can('fees_reports', 'is_view')) {
            $this->fail('You do not have permission to perform this action', 403);
        }
        $branch = $this->branch();
        $classId = (int) $this->input->get('class_id');
        $sectionId = (int) $this->input->get('section_id');
        $sql = "SELECT s.id as student_id, CONCAT_WS(' ', s.first_name, s.last_name) as name, s.register_no, c.name as class_name, se.name as section_name, e.roll,
                  IFNULL(SUM(IF(ft.system=1, fa.prev_due, gd.amount)),0) as total
                FROM enroll e INNER JOIN student s ON s.id = e.student_id
                INNER JOIN fee_allocation fa ON fa.student_id = s.id AND fa.session_id = e.session_id
                LEFT JOIN fee_groups_details gd ON gd.fee_groups_id = fa.group_id LEFT JOIN fees_type ft ON ft.id = gd.fee_type_id
                LEFT JOIN class c ON c.id = e.class_id LEFT JOIN section se ON se.id = e.section_id
                WHERE e.branch_id = ? AND e.session_id = ?";
        $args = array($branch, get_session_id());
        if ($classId) {
            $sql .= ' AND e.class_id = ?';
            $args[] = $classId;
        }
        if ($sectionId) {
            $sql .= ' AND e.section_id = ?';
            $args[] = $sectionId;
        }
        $sql .= ' GROUP BY s.id ORDER BY c.name_numeric, e.roll LIMIT 500';
        $rows = $this->db->query($sql, $args)->result_array();
        $out = array();
        foreach ($rows as $r) {
            $p = $this->db->query("SELECT IFNULL(SUM(h.amount),0) a, IFNULL(SUM(h.discount),0) d FROM fee_payment_history h INNER JOIN fee_allocation fa ON fa.id = h.allocation_id WHERE fa.student_id = ? AND fa.session_id = ?",
                array($r['student_id'], get_session_id()))->row_array();
            $r['paid'] = (float) $p['a'];
            $r['discount'] = (float) $p['d'];
            $r['balance'] = (float) ($r['total'] - $p['a'] - $p['d']);
            if ($r['balance'] > 0) {
                $out[] = $r;
            }
        }
        $this->ok($out);
    }

    public function collect()
    {
        $this->require_staff();
        $this->require_perm('collect_fees', 'is_add');
        $alloc = (int) $this->input->post('allocation_id');
        $type = (int) $this->input->post('type_id');
        $amount = (float) $this->input->post('amount');
        $discount = (float) $this->input->post('discount');
        $fine = (float) $this->input->post('fine');
        $payVia = $this->input->post('pay_via');
        $date = date('Y-m-d', strtotime($this->input->post('date') ?: 'now'));
        if (!$alloc || !$type || $amount <= 0 || empty($payVia)) {
            $this->fail('allocation_id, type_id, amount and pay_via are required', 422);
        }
        $fa = $this->db->get_where('fee_allocation', array('id' => $alloc))->row_array();
        if (empty($fa) || ($this->branch_id && $fa['branch_id'] != $this->branch_id)) {
            $this->fail('Invoice not found', 404);
        }
        $b = $this->fees_model->getBalance($alloc, $type);
        if (($amount + $discount) > $b['balance'] + 0.001) {
            $this->fail('Amount is greater than the remaining balance (' . $b['balance'] . ')', 422);
        }
        $this->db->insert('fee_payment_history', array(
            'allocation_id' => $alloc, 'type_id' => $type, 'collect_by' => $this->user_id,
            'amount' => $amount - $discount, 'discount' => $discount, 'fine' => $fine, 'pay_via' => $payVia,
            'remarks' => (string) $this->input->post('remarks'), 'date' => $date,
        ));
        $historyId = $this->db->insert_id();
        if ($this->input->post('account_id')) {
            $this->fees_model->saveTransaction(array('account_id' => $this->input->post('account_id'), 'amount' => ($amount + $fine) - $discount, 'date' => $date), $historyId);
        }
        $this->ok(array('payment_id' => $historyId), 'Payment saved');
    }
}
