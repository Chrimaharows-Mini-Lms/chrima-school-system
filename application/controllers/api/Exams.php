<?php defined('BASEPATH') or exit('No direct script access allowed');
require_once APPPATH . 'core/Api_Controller.php';

/**
 * GET  /api/exams/subjects?class_id=&section_id=&exam_id=             subjects scheduled for the exam (mark entry)
 * GET  /api/exams/marks_sheet?class_id=&section_id=&exam_id=&subject_id=   perm exam_mark (view)
 * POST /api/exams/save_marks   {class_id,section_id,exam_id,subject_id,items:[{student_id,absent,assessment:{distId:value}}]}  (add)
 * GET  /api/exams/timetable?exam_id=&class_id=&section_id=&student_id=
 * GET  /api/exams/results?student_id=&exam_id=
 * GET  /api/exams/grades
 */
class Exams extends Api_Controller
{
    public function grades()
    {
        $this->db->select('id,name,grade_point,lower_mark,upper_mark,remark')->from('grade');
        if ($this->branch_id) {
            $this->db->where('branch_id', $this->branch_id);
        }
        $this->ok($this->db->order_by('upper_mark', 'desc')->get()->result_array());
    }

    private function grade_for($percent, $branch)
    {
        static $cache = array();
        if (!isset($cache[$branch])) {
            $cache[$branch] = $this->db->get_where('grade', array('branch_id' => $branch))->result_array();
        }
        foreach ($cache[$branch] as $g) {
            if ($percent >= $g['lower_mark'] && $percent <= $g['upper_mark']) {
                return array('name' => $g['name'], 'point' => $g['grade_point']);
            }
        }
        return array('name' => '', 'point' => '');
    }

    public function subjects()
    {
        $this->require_staff();
        $this->require_perm('exam_mark', 'is_view');
        $branch = $this->branch();
        $rows = $this->db->select('sub.id, sub.name')->from('timetable_exam t')->join('subject sub', 'sub.id = t.subject_id')
            ->where(array('t.class_id' => (int) $this->input->get('class_id'), 't.section_id' => (int) $this->input->get('section_id'),
                't.exam_id' => (int) $this->input->get('exam_id'), 't.session_id' => get_session_id(), 't.branch_id' => $branch))
            ->group_by('sub.id')->get()->result_array();
        $this->ok($rows);
    }

    public function marks_sheet()
    {
        $this->require_staff();
        $this->require_perm('exam_mark', 'is_view');
        $branch = $this->branch();
        $classId = (int) $this->input->get('class_id');
        $sectionId = (int) $this->input->get('section_id');
        $examId = (int) $this->input->get('exam_id');
        $subjectId = (int) $this->input->get('subject_id');
        $this->load->model('exam_model');
        $tt = $this->exam_model->getTimetableDetail($classId, $sectionId, $examId, $subjectId);
        if (empty($tt)) {
            $this->fail('This subject is not scheduled in the exam timetable', 404);
        }
        $dist = array();
        foreach (json_decode($tt['mark_distribution'], true) as $id => $v) {
            $dist[] = array('id' => (int) $id, 'name' => get_type_name_by_id('exam_mark_distribution', $id), 'full_mark' => $v['full_mark'], 'pass_mark' => $v['pass_mark']);
        }
        $students = array();
        foreach ($this->exam_model->getMarkAndStudent($branch, $classId, $sectionId, $examId, $subjectId) as $r) {
            $marks = json_decode($r['get_mark'], true);
            $students[] = array('student_id' => (int) $r['student_id'], 'name' => trim($r['first_name'] . ' ' . $r['last_name']),
                'roll' => $r['roll'], 'register_no' => $r['register_no'], 'absent' => $r['get_abs'] === 'on', 'marks' => $marks ? (object) $marks : (object) array());
        }
        $this->ok(array('distributions' => $dist, 'students' => $students));
    }

    public function save_marks()
    {
        $this->require_staff();
        $this->require_perm('exam_mark', 'is_add');
        $branch = $this->branch();
        $classId = (int) $this->input->post('class_id');
        $sectionId = (int) $this->input->post('section_id');
        $examId = (int) $this->input->post('exam_id');
        $subjectId = (int) $this->input->post('subject_id');
        $items = $this->input->post('items');
        if (!$classId || !$examId || !$subjectId || !is_array($items)) {
            $this->fail('class_id, section_id, exam_id, subject_id and items are required', 422);
        }
        $this->load->model('exam_model');
        $tt = $this->exam_model->getTimetableDetail($classId, $sectionId, $examId, $subjectId);
        if (empty($tt)) {
            $this->fail('This subject is not scheduled in the exam timetable', 404);
        }
        $dist = json_decode($tt['mark_distribution'], true);
        foreach ($items as $v) {
            $absent = !empty($v['absent']);
            $ass = array();
            foreach ($dist as $id => $cfg) {
                $val = isset($v['assessment'][$id]) ? trim((string) $v['assessment'][$id]) : '';
                if ($val !== '' && !$absent) {
                    if (!is_numeric($val) || $val < 0 || $val > $cfg['full_mark']) {
                        $this->fail('Invalid mark for student ' . (int) $v['student_id'] . ' (max ' . $cfg['full_mark'] . ')', 422);
                    }
                }
                $ass[$id] = $val;
            }
            $key = array('student_id' => (int) $v['student_id'], 'exam_id' => $examId, 'class_id' => $classId, 'section_id' => $sectionId,
                'subject_id' => $subjectId, 'branch_id' => $branch, 'session_id' => get_session_id());
            $exists = $this->db->get_where('mark', $key)->row();
            $incomplete = in_array('', $ass, true) && !$absent;
            $markJson = $absent ? null : json_encode($ass);
            $absentFlag = $absent ? 'on' : '';
            if ($exists) {
                if ($incomplete) {
                    $this->db->delete('mark', array('id' => $exists->id));
                } else {
                    $this->db->update('mark', array('mark' => $markJson, 'absent' => $absentFlag), array('id' => $exists->id));
                }
            } elseif (!$incomplete) {
                $key['mark'] = $markJson;
                $key['absent'] = $absentFlag;
                $this->db->insert('mark', $key);
            }
        }
        $this->ok(null, 'Marks saved');
    }

    public function timetable()
    {
        $examId = (int) $this->input->get('exam_id');
        $classId = (int) $this->input->get('class_id');
        $sectionId = (int) $this->input->get('section_id');
        if (!$this->is_staff()) {
            $d = $this->application_model->getStudentDetails($this->resolve_student_id());
            if (empty($d)) {
                $this->fail('Student not found', 404);
            }
            $classId = $d['class_id'];
            $sectionId = $d['section_id'];
        } else {
            $this->require_perm('exam_timetable', 'is_view');
        }
        $this->db->select('t.id,t.exam_id,t.exam_date,t.time_start,t.time_end,t.mark_distribution,sub.name as subject_name,h.hall_no,e.name as exam_name')
            ->from('timetable_exam t')->join('subject sub', 'sub.id = t.subject_id', 'left')->join('exam_hall h', 'h.id = t.hall_id', 'left')
            ->join('exam e', 'e.id = t.exam_id', 'left')
            ->where(array('t.class_id' => $classId, 't.section_id' => $sectionId, 't.session_id' => get_session_id()));
        if ($examId) {
            $this->db->where('t.exam_id', $examId);
        }
        if ($this->branch_id) {
            $this->db->where('t.branch_id', $this->branch_id);
        }
        $rows = $this->db->order_by('t.exam_date', 'asc')->get()->result_array();
        foreach ($rows as &$r) {
            $full = 0;
            $d = json_decode($r['mark_distribution'], true);
            if (is_array($d)) {
                foreach ($d as $x) {
                    $full += (float) $x['full_mark'];
                }
            }
            $r['full_mark'] = $full;
            unset($r['mark_distribution']);
        }
        $this->ok($rows);
    }

    /** published results of a student (student / parent) or any student for staff with report_card permission */
    public function results()
    {
        if ($this->is_staff()) {
            $this->require_perm('report_card', 'is_view');
        }
        $sid = $this->resolve_student_id();
        $d = $this->application_model->getStudentDetails($sid);
        if (empty($d)) {
            $this->fail('Student not found', 404);
        }
        $branch = $d['branch_id'];
        $examFilter = (int) $this->input->get('exam_id');
        $this->db->select('m.exam_id, m.subject_id, m.mark, m.absent, e.name as exam_name, sub.name as subject_name')
            ->from('mark m')->join('exam e', 'e.id = m.exam_id')->join('subject sub', 'sub.id = m.subject_id')
            ->where(array('m.student_id' => $sid, 'm.session_id' => get_session_id()));
        if ($examFilter) {
            $this->db->where('m.exam_id', $examFilter);
        }
        $rows = $this->db->order_by('m.exam_id', 'desc')->get()->result_array();
        $exams = array();
        foreach ($rows as $r) {
            $tt = $this->db->select('mark_distribution')->get_where('timetable_exam', array('exam_id' => $r['exam_id'], 'subject_id' => $r['subject_id'],
                'class_id' => $d['class_id'], 'section_id' => $d['section_id'], 'session_id' => get_session_id()))->row_array();
            $dist = $tt ? json_decode($tt['mark_distribution'], true) : array();
            $got = json_decode($r['mark'], true);
            $total = 0;
            $full = 0;
            $parts = array();
            foreach ((array) $dist as $id => $cfg) {
                $val = isset($got[$id]) ? (float) $got[$id] : 0;
                $total += $val;
                $full += (float) $cfg['full_mark'];
                $parts[] = array('name' => get_type_name_by_id('exam_mark_distribution', $id), 'mark' => $val, 'full_mark' => (float) $cfg['full_mark'], 'pass_mark' => (float) $cfg['pass_mark']);
            }
            $absent = $r['absent'] === 'on';
            $pct = ($full > 0 && !$absent) ? round($total / $full * 100, 2) : 0;
            $g = $absent ? array('name' => 'Absent', 'point' => '') : $this->grade_for($pct, $branch);
            $exams[$r['exam_id']]['exam_id'] = (int) $r['exam_id'];
            $exams[$r['exam_id']]['exam_name'] = $r['exam_name'];
            $exams[$r['exam_id']]['subjects'][] = array('subject' => $r['subject_name'], 'parts' => $parts, 'total' => $total, 'full_mark' => $full,
                'percent' => $pct, 'grade' => $g['name'], 'grade_point' => $g['point'], 'absent' => $absent);
        }
        foreach ($exams as &$e) {
            $t = 0;
            $f = 0;
            foreach ($e['subjects'] as $s) {
                $t += $s['total'];
                $f += $s['full_mark'];
            }
            $e['grand_total'] = $t;
            $e['grand_full'] = $f;
            $e['percent'] = $f > 0 ? round($t / $f * 100, 2) : 0;
        }
        $this->ok(array_values($exams));
    }
}
