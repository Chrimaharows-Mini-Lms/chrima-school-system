<?php defined('BASEPATH') or exit('No direct script access allowed');
require_once APPPATH . 'core/Api_Controller.php';

/** GET /api/dashboard */
class Dashboard extends Api_Controller
{
    public function index()
    {
        if ($this->is_staff()) {
            $this->ok($this->staff_dashboard());
        }
        $this->ok($this->family_dashboard());
    }

    private function bw($alias = '')
    {
        if ($this->branch_id) {
            $this->db->where(($alias ? $alias . '.' : '') . 'branch_id', $this->branch_id);
        }
    }

    private function staff_dashboard()
    {
        $sid = get_session_id();
        $today = date('Y-m-d');
        $out = array('type' => 'staff');

        $this->bw();
        $out['students'] = (int) $this->db->where('session_id', $sid)->count_all_results('enroll');

        $this->db->from('staff s')->join('login_credential l', 'l.user_id = s.id AND l.role NOT IN (6,7)', 'inner')->where('l.role !=', 1)->where('l.active', 1);
        $this->bw('s');
        $out['employees'] = (int) $this->db->count_all_results();

        $this->db->from('staff s')->join('login_credential l', 'l.user_id = s.id AND l.role = 3', 'inner')->where('l.active', 1);
        $this->bw('s');
        $out['teachers'] = (int) $this->db->count_all_results();

        $this->bw();
        $out['parents'] = (int) $this->db->count_all_results('parent');

        // today's student attendance
        $q = $this->db->select("SUM(status='P') as present, SUM(status='A') as absent, SUM(status='L') as late, COUNT(id) as total")->where('date', $today);
        $this->bw();
        $att = $this->db->get('student_attendance')->row_array();
        $out['attendance_today'] = array(
            'present' => (int) $att['present'], 'absent' => (int) $att['absent'],
            'late' => (int) $att['late'], 'total' => (int) $att['total'],
        );

        // fees collected this month
        $this->db->select('IFNULL(SUM(h.amount),0) as amt')->from('fee_payment_history h')
            ->join('fee_allocation fa', 'fa.id = h.allocation_id', 'inner')
            ->where("DATE_FORMAT(h.date,'%Y-%m') =", date('Y-m'));
        if ($this->branch_id) {
            $this->db->where('fa.branch_id', $this->branch_id);
        }
        $out['fees_collected_month'] = (float) $this->db->get()->row()->amt;

        // income vs expense (current month) from accounting transactions
        $this->db->select("IFNULL(SUM(CASE WHEN type='deposit' THEN amount END),0) as income, IFNULL(SUM(CASE WHEN type='expense' THEN amount END),0) as expense", false)
            ->where("DATE_FORMAT(date,'%Y-%m') =", date('Y-m'));
        $this->bw();
        $tr = $this->db->get('transactions')->row_array();
        $out['income_month'] = (float) $tr['income'];
        $out['expense_month'] = (float) $tr['expense'];

        $out['events'] = $this->upcoming_events(5);
        $out['birthdays'] = $this->birthdays_today();

        if ($this->role_id == 3) {
            $out['my_classes'] = $this->db->select('c.name as class_name, s.name as section_name, ta.class_id, ta.section_id')
                ->from('teacher_allocation ta')->join('class c', 'c.id = ta.class_id', 'left')->join('section s', 's.id = ta.section_id', 'left')
                ->where('ta.teacher_id', $this->user_id)->where('ta.session_id', $sid)->get()->result_array();
        }
        return $out;
    }

    private function family_dashboard()
    {
        $sid = get_session_id();
        $kids = array();
        foreach ($this->my_student_ids() as $id) {
            $d = $this->application_model->getStudentDetails($id);
            if (empty($d)) {
                continue;
            }
            $month = date('Y-m');
            $att = $this->db->select("SUM(a.status='P') p, SUM(a.status='A') a, SUM(a.status='L') l, COUNT(a.id) t")
                ->from('student_attendance a')->join('enroll e', 'e.id = a.enroll_id')
                ->where('e.student_id', $id)->where('e.session_id', $sid)->where("DATE_FORMAT(a.date,'%Y-%m') =", $month)->get()->row_array();
            $fees = $this->fee_totals($id);
            $hw = $this->db->from('homework h')->where(array('h.class_id' => $d['class_id'], 'h.section_id' => $d['section_id'], 'h.session_id' => $sid))
                ->where('h.date_of_submission >=', date('Y-m-d'))->where('h.status', 0)->count_all_results();
            $kids[] = array(
                'student_id' => (int) $id,
                'name' => trim($d['first_name'] . ' ' . $d['last_name']),
                'class_name' => $d['class_name'], 'section_name' => $d['section_name'],
                'photo' => $this->img('student', $d['photo']),
                'attendance_month' => array('present' => (int) $att['p'], 'absent' => (int) $att['a'], 'late' => (int) $att['l'], 'total' => (int) $att['t']),
                'fees' => $fees,
                'pending_homework' => (int) $hw,
            );
        }
        return array('type' => $this->user_type(), 'students' => $kids, 'events' => $this->upcoming_events(5));
    }

    private function upcoming_events($limit)
    {
        $this->db->select('id,title,remark,start_date,end_date,type,image')->where('status', 1)
            ->where('end_date >=', date('Y-m-d'))->order_by('start_date', 'asc')->limit($limit);
        if ($this->branch_id) {
            $this->db->group_start()->where('branch_id', $this->branch_id)->or_where('branch_id', 0)->group_end();
        }
        return $this->db->get('event')->result_array();
    }

    private function birthdays_today()
    {
        $md = date('m-d');
        $this->db->select("CONCAT_WS(' ', s.first_name, s.last_name) as name, 'student' as kind, s.photo", false)
            ->from('student s')->join('enroll e', 'e.student_id = s.id')->where("DATE_FORMAT(s.birthday,'%m-%d') =", $md)->where('e.session_id', get_session_id());
        if ($this->branch_id) {
            $this->db->where('e.branch_id', $this->branch_id);
        }
        $a = $this->db->limit(20)->get()->result_array();
        $this->db->select("name, 'staff' as kind, photo", false)->from('staff')->where("DATE_FORMAT(birthday,'%m-%d') =", $md);
        if ($this->branch_id) {
            $this->db->where('branch_id', $this->branch_id);
        }
        $b = $this->db->limit(20)->get()->result_array();
        foreach ($a as &$r) {
            $r['photo'] = $this->img('student', $r['photo']);
        }
        foreach ($b as &$r) {
            $r['photo'] = $this->img('staff', $r['photo']);
        }
        return array_merge($a, $b);
    }
}
