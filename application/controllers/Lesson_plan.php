<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Weekly Lesson Plans (English + Amharic forms)
 * Teacher: create / edit / submit.  Admin: review (approve or return with a comment).
 * Everyone involved is notified through the internal message inbox (bell icon).
 */
class Lesson_plan extends Admin_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('lesson_plan_model');
        $this->load->model('communication_model');
        if (!$this->lesson_plan_model->isTeacher() && !$this->lesson_plan_model->isReviewer()) {
            access_denied();
        }
    }

    // ------------------------------------------------------------ helpers
    private function branchID()
    {
        return $this->application_model->get_branch_id();
    }

    private function yearLabel()
    {
        $row = $this->db->where('id', get_session_id())->get('schoolyear')->row_array();
        return !empty($row['school_year']) ? $row['school_year'] : '';
    }

    private function render($sub, $title)
    {
        $this->data['sub_page'] = $sub;
        $this->data['main_menu'] = 'lesson_plan';
        $this->data['title'] = $title;
        $this->load->view('layout/index', $this->data);
    }

    private function loadAccessible($id)
    {
        $plan = $this->lesson_plan_model->getPlan($id);
        if (empty($plan)) {
            access_denied();
        }
        if ($this->lesson_plan_model->isTeacher()) {
            if ((int)$plan['teacher_id'] !== (int)get_loggedin_user_id()) {
                access_denied();
            }
        } elseif (!is_superadmin_loggedin() && (int)$plan['branch_id'] !== (int)$this->branchID()) {
            access_denied();
        }
        return $plan;
    }

    private function planLabel($plan)
    {
        return get_type_name_by_id('class', $plan['class_id']) . ' ' . get_type_name_by_id('section', $plan['section_id'])
            . ' - ' . get_type_name_by_id('subject', $plan['subject_id']) . ' (week of ' . $plan['week_start'] . ')';
    }

    private function notifyLink($id)
    {
        return '<p><a href="' . base_url('lesson_plan/view/' . $id) . '">Open the lesson plan</a></p>';
    }

    // ------------------------------------------------------------ list
    public function index()
    {
        $isTeacher = $this->lesson_plan_model->isTeacher();
        $week = $this->input->get('week');
        $filters = array();
        if ($isTeacher) {
            $filters['teacher_id'] = get_loggedin_user_id();
            $filters['branch_id'] = $this->branchID();
            if (empty($week)) {
                $week = date('Y-m-d');
            }
        } elseif (!is_superadmin_loggedin()) {
            $filters['branch_id'] = $this->branchID();
        }
        if (!empty($week)) {
            $range = $this->lesson_plan_model->weekRange($week);
            $filters['week_start'] = $range[0];
            $this->data['week_range'] = $range;
        }
        $status = $this->input->get('status');
        if (!$isTeacher && !empty($status)) {
            $filters['status'] = $status;
        }
        $this->data['week'] = $week;
        $this->data['status'] = $status;
        $this->data['plans'] = $this->lesson_plan_model->listPlans($filters);
        $this->data['is_teacher'] = $isTeacher;
        $this->render('lesson_plan/index', 'Lesson Plan');
    }

    // ------------------------------------------------------------ create
    public function create()
    {
        if (!$this->lesson_plan_model->isTeacher()) {
            access_denied();
        }
        $branchID = $this->branchID();
        $options = $this->lesson_plan_model->teacherOptions(get_loggedin_user_id(), $branchID);
        if ($_POST) {
            $opt = (string)$this->input->post('option');
            $lang = ($this->input->post('lang') === 'am') ? 'am' : 'en';
            $week = $this->input->post('week');
            if (!isset($options[$opt]) || empty($week)) {
                set_alert('error', 'Please choose the week and one of your class / subject assignments.');
                redirect('lesson_plan/create');
            }
            $o = $options[$opt];
            $range = $this->lesson_plan_model->weekRange($week);
            $where = array(
                'teacher_id' => get_loggedin_user_id(), 'class_id' => $o['class_id'], 'section_id' => $o['section_id'],
                'subject_id' => $o['subject_id'], 'week_start' => $range[0], 'lang' => $lang,
            );
            $exists = $this->db->where($where)->get('lesson_plan')->row_array();
            if (!empty($exists)) {
                set_alert('success', 'A lesson plan for this week already exists - opening it.');
                redirect('lesson_plan/' . (in_array($exists['status'], array('draft', 'returned')) ? 'edit/' : 'view/') . $exists['id']);
            }
            $teacher = $this->db->select('name')->where('id', get_loggedin_user_id())->get('staff')->row_array();
            $form = array(
                'teacher_name' => isset($teacher['name']) ? $teacher['name'] : '',
                'subject' => get_type_name_by_id('subject', $o['subject_id']),
                'class_section' => get_type_name_by_id('class', $o['class_id']) . ' - ' . get_type_name_by_id('section', $o['section_id']),
                'week' => date('d M', strtotime($range[0])) . ' - ' . date('d M Y', strtotime($range[1])),
                'date_from' => $range[0],
                'date_to' => date('Y-m-d', strtotime('+4 days', strtotime($range[0]))),
                'rows' => array(array()),
            );
            $this->db->insert('lesson_plan', array_merge($where, array(
                'branch_id' => $branchID, 'session_id' => get_session_id(), 'week_end' => $range[1],
                'data' => json_encode($form, JSON_UNESCAPED_UNICODE), 'status' => 'draft', 'created_at' => date('Y-m-d H:i:s'),
            )));
            redirect('lesson_plan/edit/' . $this->db->insert_id());
        }
        $this->data['options'] = $options;
        $this->data['week'] = $this->input->get('week') ?: date('Y-m-d');
        $this->render('lesson_plan/create', 'New Lesson Plan');
    }

    // ------------------------------------------------------------ edit / save
    public function edit($id = 0)
    {
        $plan = $this->loadAccessible($id);
        if (!$this->lesson_plan_model->isTeacher() || !in_array($plan['status'], array('draft', 'returned'))) {
            set_alert('error', 'This lesson plan can no longer be edited.');
            redirect('lesson_plan/view/' . $id);
        }
        $this->data['plan'] = $plan;
        $this->data['groups'] = $this->lesson_plan_model->checkGroups($plan['lang']);
        $this->data['school'] = get_global_setting('institute_name');
        $this->data['year'] = $this->yearLabel();
        $this->render('lesson_plan/edit', 'Edit Lesson Plan');
    }

    public function save()
    {
        if (!$_POST || !$this->lesson_plan_model->isTeacher()) {
            access_denied();
        }
        $id = (int)$this->input->post('id');
        $plan = $this->loadAccessible($id);
        if (!in_array($plan['status'], array('draft', 'returned'))) {
            set_alert('error', 'This lesson plan can no longer be edited.');
            redirect('lesson_plan/view/' . $id);
        }
        $form = $this->lesson_plan_model->cleanForm($this->input->post('f'));
        $submit = ($this->input->post('action') === 'submit');
        if ($submit) {
            $hasContent = false;
            if (!empty($form['rows'])) {
                foreach ($form['rows'] as $r) {
                    $topic = isset($r['topics']) ? $r['topics'] : (isset($r['main_topic']) ? $r['main_topic'] : '');
                    if ($topic !== '') {
                        $hasContent = true;
                    }
                }
            }
            if (!$hasContent) {
                $this->db->where('id', $id)->update('lesson_plan', array('data' => json_encode($form, JSON_UNESCAPED_UNICODE), 'updated_at' => date('Y-m-d H:i:s')));
                set_alert('error', 'Please fill in at least one lesson (topic) before submitting. Your work was saved as a draft.');
                redirect('lesson_plan/edit/' . $id);
            }
        }
        $upd = array('data' => json_encode($form, JSON_UNESCAPED_UNICODE), 'updated_at' => date('Y-m-d H:i:s'));
        if ($submit) {
            $upd['status'] = 'submitted';
            $upd['submitted_at'] = date('Y-m-d H:i:s');
        }
        $this->db->where('id', $id)->update('lesson_plan', $upd);

        if ($submit) {
            $label = $this->planLabel($plan);
            $teacherName = isset($form['teacher_name']) && $form['teacher_name'] !== '' ? $form['teacher_name'] : $plan['teacher_name'];
            foreach ($this->lesson_plan_model->reviewers($plan['branch_id']) as $rv) {
                $this->communication_model->notify($rv['role'], $rv['id'], 'Lesson plan submitted for review',
                    '<p><strong>' . html_escape($teacherName) . '</strong> submitted a lesson plan: ' . html_escape($label) . '.</p>' . $this->notifyLink($id));
            }
            $this->communication_model->notify(3, $plan['teacher_id'], 'Your lesson plan was submitted',
                '<p>Your lesson plan ' . html_escape($label) . ' was submitted and is waiting for review.</p>' . $this->notifyLink($id));
            set_alert('success', 'Lesson plan submitted for review.');
            redirect('lesson_plan/view/' . $id);
        }
        set_alert('success', 'Draft saved.');
        redirect('lesson_plan/edit/' . $id);
    }

    public function delete($id = 0)
    {
        $plan = $this->loadAccessible($id);
        if ($this->lesson_plan_model->isTeacher() && $plan['status'] === 'draft') {
            $this->db->where('id', $id)->delete('lesson_plan');
            set_alert('success', 'Draft deleted.');
        } else {
            set_alert('error', 'Only your own drafts can be deleted.');
        }
        redirect('lesson_plan');
    }

    // ------------------------------------------------------------ view / review
    public function view($id = 0)
    {
        $plan = $this->loadAccessible($id);
        $this->data['plan'] = $plan;
        $this->data['groups'] = $this->lesson_plan_model->checkGroups($plan['lang']);
        $this->data['school'] = get_global_setting('institute_name');
        $this->data['year'] = $this->yearLabel();
        $this->data['can_review'] = $this->lesson_plan_model->isReviewer() && $plan['status'] === 'submitted';
        $this->data['can_edit'] = $this->lesson_plan_model->isTeacher() && in_array($plan['status'], array('draft', 'returned'));
        $this->data['can_track'] = $this->lesson_plan_model->isTeacher() && $plan['status'] === 'approved';
        $this->render('lesson_plan/view', 'Lesson Plan');
    }

    public function review()
    {
        if (!$_POST || !$this->lesson_plan_model->isReviewer()) {
            access_denied();
        }
        $id = (int)$this->input->post('id');
        $plan = $this->loadAccessible($id);
        if ($plan['status'] !== 'submitted') {
            set_alert('error', 'This lesson plan is not waiting for review.');
            redirect('lesson_plan/view/' . $id);
        }
        $decision = $this->input->post('decision');
        $comment = trim((string)$this->input->post('comment'));
        if ($decision !== 'approve' && $decision !== 'return') {
            redirect('lesson_plan/view/' . $id);
        }
        if ($decision === 'return' && $comment === '') {
            set_alert('error', 'Please write a comment explaining what the teacher must fix.');
            redirect('lesson_plan/view/' . $id);
        }
        $this->db->where('id', $id)->update('lesson_plan', array(
            'status' => ($decision === 'approve') ? 'approved' : 'returned',
            'admin_comment' => $comment, 'reviewed_by' => get_loggedin_user_id(), 'reviewed_at' => date('Y-m-d H:i:s'),
        ));
        $label = $this->planLabel($plan);
        $verb = ($decision === 'approve') ? 'approved' : 'returned for correction';
        $body = '<p>Lesson plan ' . html_escape($label) . ' was <strong>' . $verb . '</strong>.</p>';
        if ($comment !== '') {
            $body .= '<p>Comment: ' . nl2br(html_escape($comment)) . '</p>';
        }
        $body .= $this->notifyLink($id);
        $subject = ($decision === 'approve') ? 'Lesson plan approved' : 'Lesson plan returned - changes needed';
        $this->communication_model->notify(3, $plan['teacher_id'], $subject, $body);
        foreach ($this->lesson_plan_model->reviewers($plan['branch_id']) as $rv) {
            if ($rv['role'] == loggedin_role_id() && $rv['id'] == get_loggedin_user_id()) {
                continue;
            }
            $this->communication_model->notify($rv['role'], $rv['id'], $subject, $body);
        }
        set_alert('success', ($decision === 'approve') ? 'Lesson plan approved.' : 'Lesson plan returned to the teacher.');
        redirect('lesson_plan/view/' . $id);
    }

    /** Teacher ticks which approved lessons have been taught. */
    public function progress()
    {
        if (!$_POST || !$this->lesson_plan_model->isTeacher()) {
            access_denied();
        }
        $id = (int)$this->input->post('id');
        $plan = $this->loadAccessible($id);
        if ($plan['status'] !== 'approved') {
            redirect('lesson_plan/view/' . $id);
        }
        $done = $this->input->post('done');
        $note = $this->input->post('note');
        $prog = array();
        $count = isset($plan['form']['rows']) ? count($plan['form']['rows']) : 0;
        for ($i = 0; $i < $count; $i++) {
            $prog[$i] = array(
                'done' => (is_array($done) && isset($done[$i])) ? 1 : 0,
                'note' => (is_array($note) && isset($note[$i])) ? mb_substr(trim((string)$note[$i]), 0, 500, 'UTF-8') : '',
            );
        }
        $this->db->where('id', $id)->update('lesson_plan', array('progress' => json_encode($prog, JSON_UNESCAPED_UNICODE)));
        set_alert('success', 'Progress saved.');
        redirect('lesson_plan/view/' . $id);
    }

    // ------------------------------------------------------------ print / download
    public function print_doc($id = 0, $mode = 'print')
    {
        $plan = $this->loadAccessible($id);
        $data = array(
            'plan' => $plan, 'groups' => $this->lesson_plan_model->checkGroups($plan['lang']),
            'school' => get_global_setting('institute_name'), 'year' => $this->yearLabel(), 'mode' => $mode,
        );
        if ($mode === 'doc') {
            $name = preg_replace('/[^A-Za-z0-9_\-]+/', '_', 'Lesson_plan_' . $plan['week_start'] . '_' . $plan['id']);
            header('Content-Type: application/msword; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $name . '.doc"');
        }
        $this->load->view('lesson_plan/print', $data);
    }
}
