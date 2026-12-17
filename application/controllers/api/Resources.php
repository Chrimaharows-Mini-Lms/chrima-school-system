<?php defined('BASEPATH') or exit('No direct script access allowed');
require_once APPPATH . 'core/Api_Controller.php';

/**
 * Permission-aware list endpoints for the remaining modules.
 *
 * GET /api/resources/catalog            -> which resources the logged-in account can open
 * GET /api/resources/list/{name}?q=&page=&limit=
 *
 * Every resource is declared once in $this->registry(); adding a module = adding one entry.
 *   perm : permission prefix required (staff). null = no permission needed
 *   who  : 'staff' (staff only) | 'all' (every account, rows are scoped by the 'scope' rule)
 */
class Resources extends Api_Controller
{
    private function registry()
    {
        $sid = (int) get_session_id();
        $me = (int) $this->user_id;
        $role = (int) $this->role_id;
        $cls = null;
        $sec = null;
        if (!$this->is_staff()) {
            $d = $this->application_model->getStudentDetails($this->resolve_student_id_safe());
            $cls = $d ? (int) $d['class_id'] : 0;
            $sec = $d ? (int) $d['section_id'] : 0;
        }
        return array(
            'events' => array('title' => 'Events', 'who' => 'all', 'perm' => null, 'table' => 'event t',
                'select' => 't.id,t.title,t.remark,t.type,t.start_date,t.end_date,t.image,t.status', 'branch' => 't.branch_id',
                'where' => array('t.status' => 1), 'order' => 't.start_date DESC', 'search' => array('t.title', 't.remark')),

            'library_books' => array('title' => 'Library books', 'who' => 'all', 'perm' => 'book', 'table' => 'book t',
                'joins' => array(array('book_category c', 'c.id = t.category_id', 'left')),
                'select' => 't.id,t.title,t.author,t.isbn_no,t.publisher,t.edition,t.price,t.total_stock,t.issued_copies,t.cover,c.name as category',
                'branch' => 't.branch_id', 'order' => 't.title ASC', 'search' => array('t.title', 't.author', 't.isbn_no')),

            'library_issues' => array('title' => 'My library issues', 'who' => 'all', 'perm' => null, 'table' => 'book_issues t',
                'joins' => array(array('book b', 'b.id = t.book_id', 'left')),
                'select' => 't.id,b.title as book,t.date_of_issue,t.date_of_expiry,t.return_date,t.fine_amount,t.status',
                'branch' => 't.branch_id', 'where' => array('t.user_id' => $me, 't.role_id' => $role), 'order' => 't.id DESC', 'search' => array('b.title')),

            'library_all_issues' => array('title' => 'Book issues', 'who' => 'staff', 'perm' => 'book_manage', 'table' => 'book_issues t',
                'joins' => array(array('book b', 'b.id = t.book_id', 'left')),
                'select' => 't.id,b.title as book,t.user_id,t.role_id,t.date_of_issue,t.date_of_expiry,t.return_date,t.fine_amount,t.status',
                'branch' => 't.branch_id', 'order' => 't.id DESC', 'search' => array('b.title')),

            'hostels' => array('title' => 'Hostels', 'who' => 'staff', 'perm' => 'hostel', 'table' => 'hostel t',
                'joins' => array(array('hostel_category c', 'c.id = t.category_id', 'left')), 'select' => 't.id,t.name,t.address,t.watchman,t.remarks,c.name as category',
                'branch' => 't.branch_id', 'order' => 't.name', 'search' => array('t.name')),
            'hostel_rooms' => array('title' => 'Hostel rooms', 'who' => 'staff', 'perm' => 'hostel_room', 'table' => 'hostel_room t',
                'joins' => array(array('hostel h', 'h.id = t.hostel_id', 'left')), 'select' => 't.id,t.name,h.name as hostel,t.no_beds,t.bed_fee,t.remarks',
                'branch' => 't.branch_id', 'order' => 't.name', 'search' => array('t.name', 'h.name')),

            'transport_routes' => array('title' => 'Transport routes', 'who' => 'staff', 'perm' => 'transport_route', 'table' => 'transport_route t',
                'select' => 't.id,t.name,t.start_place,t.stop_place,t.remarks', 'branch' => 't.branch_id', 'order' => 't.name', 'search' => array('t.name')),
            'transport_vehicles' => array('title' => 'Vehicles', 'who' => 'staff', 'perm' => 'transport_vehicle', 'table' => 'transport_vehicle t',
                'select' => 't.id,t.vehicle_no,t.capacity,t.insurance_renewal,t.driver_name,t.driver_phone', 'branch' => 't.branch_id', 'order' => 't.vehicle_no', 'search' => array('t.vehicle_no', 't.driver_name')),
            'transport_stoppages' => array('title' => 'Stoppages', 'who' => 'staff', 'perm' => 'transport_stoppage', 'table' => 'transport_stoppage t',
                'select' => 't.id,t.stop_position,t.stop_time,t.route_fare', 'branch' => 't.branch_id', 'order' => 't.stop_position', 'search' => array('t.stop_position')),

            'accounts' => array('title' => 'Accounts', 'who' => 'staff', 'perm' => 'account', 'table' => 'accounts t',
                'select' => 't.id,t.name,t.number,t.balance,t.description', 'branch' => 't.branch_id', 'order' => 't.name', 'search' => array('t.name', 't.number')),
            'transactions' => array('title' => 'Transactions', 'who' => 'staff', 'perm' => 'all_transactions', 'table' => 'transactions t',
                'joins' => array(array('accounts a', 'a.id = t.account_id', 'left')),
                'select' => 't.id,t.type,t.category,t.ref,t.amount,t.date,t.pay_via,t.description,a.name as account',
                'branch' => 't.branch_id', 'order' => 't.date DESC, t.id DESC', 'search' => array('t.ref', 't.description')),

            'online_exams' => array('title' => 'Online exams', 'who' => 'all', 'perm' => 'online_exam', 'table' => 'online_exam t',
                'joins' => array(array('class c', 'c.id = t.class_id', 'left'), array('subject s', 's.id = t.subject_id', 'left')),
                'select' => 't.id,t.title,t.exam_start,t.exam_end,t.duration,t.passing_mark,t.publish_status,t.publish_result,c.name as class_name,s.name as subject_name',
                'branch' => 't.branch_id', 'session' => 't.session_id', 'class_scope' => array('t.class_id', 't.section_id'),
                'order' => 't.id DESC', 'search' => array('t.title')),

            'live_classes' => array('title' => 'Live classes', 'who' => 'all', 'perm' => 'live_class', 'table' => 'live_class t',
                'joins' => array(array('class c', 'c.id = t.class_id', 'left')),
                'select' => 't.id,t.title,t.date,t.start_time,t.end_time,t.duration,t.live_class_method,t.meeting_id,t.meeting_password,t.remarks,c.name as class_name',
                'branch' => 't.branch_id', 'class_scope' => array('t.class_id', 't.section_id'), 'order' => 't.date DESC', 'search' => array('t.title')),

            'attachments' => array('title' => 'Study materials', 'who' => 'all', 'perm' => 'attachments', 'table' => 'attachments t',
                'joins' => array(array('class c', 'c.id = t.class_id', 'left'), array('subject s', 's.id = t.subject_id', 'left')),
                'select' => 't.id,t.title,t.remarks,t.date,t.file_name,t.enc_name,c.name as class_name,s.name as subject_name',
                'branch' => 't.branch_id', 'session' => 't.session_id', 'class_scope_attach' => true, 'order' => 't.id DESC', 'search' => array('t.title')),

            'awards' => array('title' => 'Awards', 'who' => 'staff', 'perm' => 'award', 'table' => 'award t',
                'select' => 't.id,t.name,t.user_id,t.role_id,t.gift_item,t.award_amount,t.award_reason,t.given_date',
                'branch' => 't.branch_id', 'session' => 't.session_id', 'order' => 't.id DESC', 'search' => array('t.name', 't.award_reason')),

            'my_payslips' => array('title' => 'My payslips', 'who' => 'staff', 'perm' => null, 'table' => 'payslip t',
                'select' => 't.id,t.month,t.year,t.basic_salary,t.total_allowance,t.total_deduction,t.net_salary,t.bill_no,t.pay_via,t.created_at',
                'where' => array('t.staff_id' => $me), 'order' => 't.id DESC'),
            'payslips' => array('title' => 'Salary payments', 'who' => 'staff', 'perm' => 'salary_payment', 'table' => 'payslip t',
                'joins' => array(array('staff s', 's.id = t.staff_id', 'left')),
                'select' => 't.id,s.name as staff,t.month,t.year,t.net_salary,t.bill_no,t.created_at', 'branch' => 't.branch_id', 'order' => 't.id DESC', 'search' => array('s.name')),
            'advance_salary' => array('title' => 'Advance salary', 'who' => 'staff', 'perm' => 'advance_salary_manage', 'table' => 'advance_salary t',
                'joins' => array(array('staff s', 's.id = t.staff_id', 'left')),
                'select' => 't.id,s.name as staff,t.amount,t.deduct_month,t.year,t.reason,t.request_date,t.status', 'branch' => 't.branch_id', 'order' => 't.id DESC', 'search' => array('s.name')),
            'my_advance_salary' => array('title' => 'My advance salary requests', 'who' => 'staff', 'perm' => null, 'table' => 'advance_salary t',
                'select' => 't.id,t.amount,t.deduct_month,t.year,t.reason,t.request_date,t.status,t.comments', 'where' => array('t.staff_id' => $me), 'order' => 't.id DESC'),

            'visitors' => array('title' => 'Visitor log', 'who' => 'staff', 'perm' => 'visitor_log', 'table' => 'visitor_log t',
                'select' => 't.id,t.name,t.number,t.date,t.entry_time,t.exit_time,t.number_of_visitor,t.note', 'branch' => 't.branch_id', 'order' => 't.id DESC', 'search' => array('t.name', 't.number')),
            'enquiries' => array('title' => 'Admission enquiries', 'who' => 'staff', 'perm' => 'enquiry', 'table' => 'enquiry t',
                'select' => 't.id,t.name,t.father_name,t.mobile_no,t.email,t.date,t.status,t.note', 'branch' => 't.branch_id', 'order' => 't.id DESC', 'search' => array('t.name', 't.mobile_no')),
            'call_logs' => array('title' => 'Call log', 'who' => 'staff', 'perm' => 'call_log', 'table' => 'call_log t',
                'select' => 't.id,t.name,t.number,t.call_type,t.date,t.start_time,t.end_time,t.note', 'branch' => 't.branch_id', 'order' => 't.id DESC', 'search' => array('t.name', 't.number')),
            'complaints' => array('title' => 'Complaints', 'who' => 'staff', 'perm' => 'complaint', 'table' => 'complaint t',
                'select' => 't.id,t.name,t.number,t.date,t.action,t.date_of_solution,t.note', 'branch' => 't.branch_id', 'order' => 't.id DESC', 'search' => array('t.name')),
            'postal' => array('title' => 'Postal records', 'who' => 'staff', 'perm' => 'postal_record', 'table' => 'postal_record t',
                'select' => 't.id,t.sender_title,t.receiver_title,t.reference_no,t.date,t.type,t.note', 'branch' => 't.branch_id', 'order' => 't.id DESC', 'search' => array('t.sender_title', 't.receiver_title')),

            'products' => array('title' => 'Inventory products', 'who' => 'staff', 'perm' => 'product', 'table' => 'product t',
                'select' => 't.id,t.name,t.code,t.purchase_price,t.sales_price,t.available_stock,t.remarks', 'branch' => 't.branch_id', 'order' => 't.name', 'search' => array('t.name', 't.code')),
            'online_admissions' => array('title' => 'Online admissions', 'who' => 'staff', 'perm' => 'online_admission', 'table' => 'online_admission t',
                'select' => "t.id,CONCAT_WS(' ',t.first_name,t.last_name) as name,t.mobile_no,t.email,t.apply_date,t.status,t.payment_status", 'branch' => 't.branch_id', 'order' => 't.id DESC', 'search' => array('t.first_name', 't.last_name', 't.mobile_no')),
            'fee_types' => array('title' => 'Fee types', 'who' => 'staff', 'perm' => 'fees_type', 'table' => 'fees_type t',
                'select' => 't.id,t.name,t.fee_code,t.description', 'branch' => 't.branch_id', 'order' => 't.name', 'search' => array('t.name')),
            'fee_groups' => array('title' => 'Fee groups', 'who' => 'staff', 'perm' => 'fees_group', 'table' => 'fee_groups t',
                'select' => 't.id,t.name,t.description', 'branch' => 't.branch_id', 'session' => 't.session_id', 'order' => 't.name', 'search' => array('t.name')),
            'promotion_history' => array('title' => 'Promotion history', 'who' => 'staff', 'perm' => 'student_promotion', 'table' => 'promotion_history t',
                'select' => 't.*', 'branch' => 't.branch_id', 'order' => 't.id DESC'),
        );
    }

    /** like resolve_student_id() but never aborts (used only to know the class scope) */
    private function resolve_student_id_safe()
    {
        $ids = $this->my_student_ids();
        $sid = (int) $this->input->get_post('student_id');
        return in_array($sid, $ids) ? $sid : (count($ids) ? $ids[0] : 0);
    }

    private function allowed($cfg)
    {
        if ($cfg['who'] === 'staff' && !$this->is_staff()) {
            return false;
        }
        if (!empty($cfg['perm']) && $this->is_staff() && !$this->can($cfg['perm'], 'is_view')) {
            return false;
        }
        return true;
    }

    public function catalog()
    {
        $out = array();
        foreach ($this->registry() as $key => $cfg) {
            if ($this->allowed($cfg)) {
                $out[] = array('key' => $key, 'title' => $cfg['title']);
            }
        }
        $this->ok($out);
    }

    /** URL: api/resources/list/{name} (mapped by the route in INSTALL.md) */
    public function list_rows($name = '')
    {
        $reg = $this->registry();
        if (!isset($reg[$name])) {
            $this->fail('Unknown resource', 404);
        }
        $cfg = $reg[$name];
        if (!$this->allowed($cfg)) {
            $this->fail('You do not have permission to perform this action', 403);
        }
        list($limit, $offset, $page) = $this->page_params();
        $this->db->start_cache();
        $this->db->from($cfg['table']);
        if (!empty($cfg['joins'])) {
            foreach ($cfg['joins'] as $j) {
                $this->db->join($j[0], $j[1], $j[2]);
            }
        }
        if (!empty($cfg['branch']) && $this->branch_id) {
            if ($name === 'events') {
                $this->db->group_start()->where($cfg['branch'], $this->branch_id)->or_where($cfg['branch'], 0)->group_end();
            } else {
                $this->db->where($cfg['branch'], $this->branch_id);
            }
        }
        if (!empty($cfg['session'])) {
            $this->db->where($cfg['session'], get_session_id());
        }
        if (!empty($cfg['where'])) {
            $this->db->where($cfg['where']);
        }
        if (!empty($cfg['class_scope']) && !$this->is_staff()) {
            $d = $this->application_model->getStudentDetails($this->resolve_student_id_safe());
            $this->db->where($cfg['class_scope'][0], $d ? $d['class_id'] : 0)->where($cfg['class_scope'][1], $d ? $d['section_id'] : 0);
        }
        if (!empty($cfg['class_scope_attach']) && !$this->is_staff()) {
            $d = $this->application_model->getStudentDetails($this->resolve_student_id_safe());
            $this->db->group_start()->where('t.class_id', $d ? $d['class_id'] : 0)->or_where('t.class_id', 0)->group_end();
        }
        $q = trim((string) $this->input->get('q'));
        if ($q !== '' && !empty($cfg['search'])) {
            $this->db->group_start();
            foreach ($cfg['search'] as $i => $col) {
                $i == 0 ? $this->db->like($col, $q) : $this->db->or_like($col, $q);
            }
            $this->db->group_end();
        }
        $this->db->stop_cache();
        $total = $this->db->count_all_results();
        $rows = $this->db->select($cfg['select'], false)->order_by($cfg['order'], '', false)->limit($limit, $offset)->get()->result_array();
        $this->db->flush_cache();
        foreach ($rows as &$r) {
            if (isset($r['image']) && $name === 'events' && $r['image']) {
                $r['image'] = base_url('uploads/frontend/events/' . $r['image']);
            }
            if (isset($r['cover'])) {
                $r['cover'] = $r['cover'] ? base_url('uploads/book_cover/' . $r['cover']) : null;
            }
            if ($name === 'attachments' && !empty($r['enc_name'])) {
                $r['file_url'] = base_url('uploads/attachments/documents/' . $r['enc_name']);
            }
        }
        $this->ok($rows, 'OK', array('meta' => array('total' => $total, 'page' => $page, 'limit' => $limit, 'title' => $cfg['title'])));
    }
}
