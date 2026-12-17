<?php defined('BASEPATH') or exit('No direct script access allowed');
require_once APPPATH . 'core/Api_Controller.php';

/**
 * Status codes (same as the web panel): P present, A absent, L late, HD half day
 *
 * GET  /api/attendance/students?class_id=&section_id=&date=         perm student_attendance (view)
 * POST /api/attendance/save_students  {date, items:[{enroll_id,attendance_id,status,remark}]}   (add)
 * GET  /api/attendance/my?student_id=&month=YYYY-MM                 student / parent
 * GET  /api/attendance/report?class_id=&section_id=&month=YYYY-MM   student_attendance_report
 * GET  /api/attendance/employees?role_id=&date=                     employee_attendance (view)
 * POST /api/attendance/save_employees {date, items:[{staff_id,attendance_id,status,remark}]}
 * GET  /api/attendance/my_staff?month=YYYY-MM                       any staff account
 */
class Attendance extends Api_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('attendance_model');
    }

    private function valid_date($d)
    {
        $t = strtotime($d);
        return $t ? date('Y-m-d', $t) : null;
    }

    public function students()
    {
        $this->require_staff();
        $this->require_perm('student_attendance', 'is_view');
        $branch = $this->branch();
        $classId = (int) $this->input->get('class_id');
        $sectionId = (int) $this->input->get('section_id');
        $date = $this->valid_date($this->input->get('date')) ?: date('Y-m-d');
        if (!$classId || !$sectionId) {
            $this->fail('class_id and section_id are required', 422);
        }
        $rows = $this->attendance_model->getStudentAttendence($classId, $sectionId, $date, $branch);
        $out = array();
        foreach ($rows as $r) {
            $out[] = array(
                'enroll_id' => (int) $r['enroll_id'], 'student_id' => (int) $r['student_id'],
                'name' => trim($r['first_name'] . ' ' . $r['last_name']), 'roll' => $r['roll'],
                'register_no' => $r['register_no'], 'attendance_id' => $r['att_id'],
                'status' => $r['att_status'], 'remark' => $r['att_remark'],
            );
        }
        $this->ok(array('date' => $date, 'weekends' => $this->application_model->getWeekends($branch), 'students' => $out));
    }

    public function save_students()
    {
        $this->require_staff();
        $this->require_perm('student_attendance', 'is_add');
        $branch = $this->branch();
        $date = $this->valid_date($this->input->post('date'));
        $items = $this->input->post('items');
        if (!$date || !is_array($items)) {
            $this->fail('date and items are required', 422);
        }
        $this->load->model('sms_model');
        foreach ($items as $v) {
            $status = isset($v['status']) ? $v['status'] : '';
            if (!in_array($status, array('P', 'A', 'L', 'HD', ''))) {
                continue;
            }
            $arr = array('enroll_id' => (int) $v['enroll_id'], 'status' => $status, 'remark' => isset($v['remark']) ? $v['remark'] : '', 'date' => $date, 'branch_id' => $branch);
            if (empty($v['attendance_id'])) {
                $this->db->insert('student_attendance', $arr);
            } else {
                $this->db->update('student_attendance', array('status' => $status, 'remark' => $arr['remark']), array('id' => (int) $v['attendance_id'], 'branch_id' => $branch));
            }
            if ($status == 'A' && !empty($v['student_id'])) {
                $arr['student_id'] = (int) $v['student_id'];
                try {
                    $this->sms_model->send_sms($arr, 3);
                } catch (Throwable $e) {
                }
            }
        }
        $this->ok(null, 'Attendance saved');
    }

    public function my()
    {
        $sid = $this->resolve_student_id();
        if (!$sid) {
            $this->fail('student_id is required', 422);
        }
        if ($this->is_staff()) {
            $this->require_perm('student_attendance_report', 'is_view');
        }
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $this->input->get('month')) ? $this->input->get('month') : date('Y-m');
        $rows = $this->db->select('a.date,a.status,a.remark')->from('student_attendance a')->join('enroll e', 'e.id = a.enroll_id')
            ->where('e.student_id', $sid)->where('e.session_id', get_session_id())->where("DATE_FORMAT(a.date,'%Y-%m') =", $month)
            ->order_by('a.date', 'asc')->get()->result_array();
        $sum = array('P' => 0, 'A' => 0, 'L' => 0, 'HD' => 0);
        foreach ($rows as $r) {
            if (isset($sum[$r['status']])) {
                $sum[$r['status']]++;
            }
        }
        $this->ok(array('month' => $month, 'records' => $rows, 'summary' => $sum));
    }

    public function report()
    {
        $this->require_staff();
        $this->require_perm('student_attendance_report', 'is_view');
        $branch = $this->branch();
        $classId = (int) $this->input->get('class_id');
        $sectionId = (int) $this->input->get('section_id');
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $this->input->get('month')) ? $this->input->get('month') : date('Y-m');
        $rows = $this->db->query("SELECT s.id as student_id, CONCAT_WS(' ', s.first_name, s.last_name) as name, e.roll,
              SUM(a.status='P') as present, SUM(a.status='A') as absent, SUM(a.status='L') as late, SUM(a.status='HD') as half_day
            FROM enroll e INNER JOIN student s ON s.id = e.student_id
            LEFT JOIN student_attendance a ON a.enroll_id = e.id AND DATE_FORMAT(a.date,'%Y-%m') = ?
            WHERE e.class_id = ? AND e.section_id = ? AND e.branch_id = ? AND e.session_id = ?
            GROUP BY e.id ORDER BY e.roll", array($month, $classId, $sectionId, $branch, get_session_id()))->result_array();
        $this->ok(array('month' => $month, 'students' => $rows));
    }

    public function employees()
    {
        $this->require_staff();
        $this->require_perm('employee_attendance', 'is_view');
        $branch = $this->branch();
        $roleId = (int) $this->input->get('role_id');
        $date = $this->valid_date($this->input->get('date')) ?: date('Y-m-d');
        if (!$roleId) {
            $this->fail('role_id is required', 422);
        }
        $rows = $this->attendance_model->getStaffAttendence($roleId, $date, $branch);
        $out = array();
        foreach ($rows as $r) {
            $out[] = array('staff_id' => (int) $r['id'], 'name' => $r['name'], 'code' => $r['staff_id'], 'attendance_id' => $r['atten_id'],
                'status' => $r['att_status'] === '0' ? '' : $r['att_status'], 'remark' => $r['att_remark']);
        }
        $this->ok(array('date' => $date, 'employees' => $out));
    }

    public function save_employees()
    {
        $this->require_staff();
        $this->require_perm('employee_attendance', 'is_add');
        $branch = $this->branch();
        $date = $this->valid_date($this->input->post('date'));
        $items = $this->input->post('items');
        if (!$date || !is_array($items)) {
            $this->fail('date and items are required', 422);
        }
        foreach ($items as $v) {
            $status = isset($v['status']) ? $v['status'] : '';
            if (!in_array($status, array('P', 'A', 'L', 'HD', ''))) {
                continue;
            }
            $remark = isset($v['remark']) ? $v['remark'] : '';
            if (empty($v['attendance_id'])) {
                $this->db->insert('staff_attendance', array('staff_id' => (int) $v['staff_id'], 'status' => $status, 'remark' => $remark, 'date' => $date, 'branch_id' => $branch));
            } else {
                $this->db->update('staff_attendance', array('status' => $status, 'remark' => $remark), array('id' => (int) $v['attendance_id'], 'branch_id' => $branch));
            }
        }
        $this->ok(null, 'Attendance saved');
    }

    public function my_staff()
    {
        $this->require_staff();
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $this->input->get('month')) ? $this->input->get('month') : date('Y-m');
        $rows = $this->db->select('date,status,remark')->where('staff_id', $this->user_id)->where("DATE_FORMAT(date,'%Y-%m') =", $month)->order_by('date')->get('staff_attendance')->result_array();
        $sum = array('P' => 0, 'A' => 0, 'L' => 0, 'HD' => 0);
        foreach ($rows as $r) {
            if (isset($sum[$r['status']])) {
                $sum[$r['status']]++;
            }
        }
        $this->ok(array('month' => $month, 'records' => $rows, 'summary' => $sum));
    }
}
