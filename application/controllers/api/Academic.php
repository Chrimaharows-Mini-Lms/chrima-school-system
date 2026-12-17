<?php defined('BASEPATH') or exit('No direct script access allowed');
require_once APPPATH . 'core/Api_Controller.php';

/**
 * GET /api/academic/branches
 * GET /api/academic/classes
 * GET /api/academic/sections?class_id=
 * GET /api/academic/subjects?class_id=&section_id=
 * GET /api/academic/timetable?class_id=&section_id=   (staff)  | ?student_id= (student/parent) | ?teacher_id=
 * GET /api/academic/exams
 * GET /api/academic/teachers
 * GET /api/academic/sessions
 */
class Academic extends Api_Controller
{
    public function branches()
    {
        $this->ok($this->db->select('id,name,school_name')->get_where('branch', array('status' => 1))->result_array());
    }

    public function sessions()
    {
        $this->ok($this->db->select('id,school_year')->order_by('id', 'desc')->get('schoolyear')->result_array());
    }

    private function restricted_teacher()
    {
        if ($this->role_id != 3 || !$this->branch_id) {
            return false;
        }
        $b = $this->db->select('teacher_restricted')->get_where('branch', array('id' => $this->branch_id))->row();
        return !empty($b) && $b->teacher_restricted == 1;
    }

    public function classes()
    {
        $this->require_staff();
        $branch = $this->branch();
        $this->db->select('c.id,c.name,c.name_numeric')->from('class c')->where('c.branch_id', $branch);
        if ($this->restricted_teacher()) {
            $this->db->join('teacher_allocation ta', 'ta.class_id = c.id AND ta.teacher_id = ' . (int) $this->user_id . ' AND ta.session_id = ' . (int) get_session_id(), 'inner')->group_by('c.id');
        }
        $this->ok($this->db->order_by('c.name_numeric', 'asc')->get()->result_array());
    }

    public function sections()
    {
        $this->require_staff();
        $classId = (int) $this->input->get('class_id');
        $this->db->select('s.id,s.name,s.capacity')->from('sections_allocation sa')
            ->join('section s', 's.id = sa.section_id', 'inner')->where('sa.class_id', $classId);
        if ($this->restricted_teacher()) {
            $this->db->join('teacher_allocation ta', 'ta.class_id = sa.class_id AND ta.section_id = sa.section_id AND ta.teacher_id = ' . (int) $this->user_id . ' AND ta.session_id = ' . (int) get_session_id(), 'inner');
        }
        $this->ok($this->db->order_by('s.name', 'asc')->get()->result_array());
    }

    public function subjects()
    {
        $classId = (int) $this->input->get('class_id');
        $sectionId = (int) $this->input->get('section_id');
        $this->db->select('sub.id,sub.name,sub.subject_code,sa.teacher_id')->from('subject_assign sa')
            ->join('subject sub', 'sub.id = sa.subject_id', 'inner')
            ->where('sa.class_id', $classId)->where('sa.session_id', get_session_id());
        if ($sectionId) {
            $this->db->where('sa.section_id', $sectionId);
        }
        if ($this->branch_id) {
            $this->db->where('sa.branch_id', $this->branch_id);
        }
        $this->ok($this->db->group_by('sub.id')->get()->result_array());
    }

    public function teachers()
    {
        $this->require_staff();
        $this->db->select('s.id,s.name,s.staff_id')->from('staff s')->join('login_credential l', 'l.user_id = s.id AND l.role = 3', 'inner')->where('l.active', 1);
        if ($this->branch_id) {
            $this->db->where('s.branch_id', $this->branch_id);
        }
        $this->ok($this->db->order_by('s.name')->get()->result_array());
    }

    public function exams()
    {
        $this->db->select('e.id,e.name,e.term_id,e.type_id,e.remark')->from('exam e')->where('e.session_id', get_session_id());
        if ($this->branch_id) {
            $this->db->where('e.branch_id', $this->branch_id);
        }
        $this->ok($this->db->order_by('e.id', 'desc')->get()->result_array());
    }

    public function timetable()
    {
        $classId = (int) $this->input->get('class_id');
        $sectionId = (int) $this->input->get('section_id');
        $teacherId = (int) $this->input->get('teacher_id');
        if (!$this->is_staff()) {
            $d = $this->application_model->getStudentDetails($this->resolve_student_id());
            if (empty($d)) {
                $this->fail('Student not found', 404);
            }
            $classId = $d['class_id'];
            $sectionId = $d['section_id'];
            $teacherId = 0;
        } elseif ($this->role_id == 3 && !$classId && !$teacherId) {
            $teacherId = $this->user_id;
        }
        $this->db->select('t.id,t.day,t.time_start,t.time_end,t.class_room,t.break,sub.name as subject_name,st.name as teacher_name,c.name as class_name,se.name as section_name')
            ->from('timetable_class t')
            ->join('subject sub', 'sub.id = t.subject_id', 'left')
            ->join('staff st', 'st.id = t.teacher_id', 'left')
            ->join('class c', 'c.id = t.class_id', 'left')
            ->join('section se', 'se.id = t.section_id', 'left')
            ->where('t.session_id', get_session_id());
        if ($teacherId) {
            $this->db->where('t.teacher_id', $teacherId);
        } else {
            $this->db->where('t.class_id', $classId)->where('t.section_id', $sectionId);
        }
        if ($this->branch_id) {
            $this->db->where('t.branch_id', $this->branch_id);
        }
        $rows = $this->db->order_by('t.time_start', 'asc')->get()->result_array();
        $days = array();
        foreach ($rows as $r) {
            $days[strtolower($r['day'])][] = $r;
        }
        $this->ok($days);
    }
}
