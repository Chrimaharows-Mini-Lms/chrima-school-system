<?php defined('BASEPATH') or exit('No direct script access allowed');
require_once APPPATH . 'core/Api_Controller.php';

/**
 * GET  /api/homework?class_id=&section_id=&subject_id=&student_id=   list
 * GET  /api/homework/view/{id}
 * POST /api/homework/create        (homework_add)   multipart: class_id, section_id, subject_id, date_of_homework, date_of_submission, description, attachment_file
 * POST /api/homework/delete/{id}   (homework delete)
 * POST /api/homework/submit        (student)        homework_id, message, attachment_file
 * GET  /api/homework/evaluation/{id}                (homework_evaluate view)
 * POST /api/homework/evaluate      {homework_id, date, items:[{student_id,evaluation_id,status(c|u),rank,remark}]}
 */
class Homework extends Api_Controller
{
    private function doc_url($row)
    {
        if (empty($row['document'])) {
            return null;
        }
        $ext = pathinfo($row['document'], PATHINFO_EXTENSION);
        return base_url('uploads/attachments/homework/' . $row['id'] . '.' . $ext);
    }

    public function index()
    {
        list($limit, $offset, $page) = $this->page_params();
        $this->db->start_cache();
        $this->db->from('homework h')
            ->join('subject sub', 'sub.id = h.subject_id', 'left')->join('class c', 'c.id = h.class_id', 'left')
            ->join('section se', 'se.id = h.section_id', 'left')->join('staff st', 'st.id = h.created_by', 'left')
            ->where('h.session_id', get_session_id());
        if ($this->is_staff()) {
            $this->require_perm('homework', 'is_view');
            if ($this->branch_id) {
                $this->db->where('h.branch_id', $this->branch_id);
            }
            foreach (array('class_id', 'section_id', 'subject_id') as $f) {
                if ((int) $this->input->get($f)) {
                    $this->db->where('h.' . $f, (int) $this->input->get($f));
                }
            }
        } else {
            $d = $this->application_model->getStudentDetails($this->resolve_student_id());
            if (empty($d)) {
                $this->fail('Student not found', 404);
            }
            $this->db->where('h.class_id', $d['class_id'])->where('h.section_id', $d['section_id'])->where('h.status', 0);
        }
        $this->db->stop_cache();
        $total = $this->db->count_all_results();
        $rows = $this->db->select('h.id,h.class_id,h.section_id,h.subject_id,h.date_of_homework,h.date_of_submission,h.description,h.document,h.status,h.evaluation_date,sub.name as subject_name,c.name as class_name,se.name as section_name,st.name as creator_name')
            ->order_by('h.id', 'desc')->limit($limit, $offset)->get()->result_array();
        $this->db->flush_cache();
        $sid = $this->is_staff() ? 0 : $this->resolve_student_id();
        foreach ($rows as &$r) {
            $r['document_url'] = $this->doc_url($r);
            if ($sid) {
                $sub = $this->db->select('id,message,file_name,created_at')->get_where('homework_submit', array('homework_id' => $r['id'], 'student_id' => $sid))->row_array();
                $ev = $this->db->select('status,rank,remark')->get_where('homework_evaluation', array('homework_id' => $r['id'], 'student_id' => $sid))->row_array();
                $r['submitted'] = !empty($sub);
                $r['evaluation'] = $ev;
            }
        }
        $this->ok($rows, 'OK', array('meta' => array('total' => $total, 'page' => $page, 'limit' => $limit)));
    }

    public function view($id = 0)
    {
        $id = (int) $id;
        $h = $this->db->select('h.*,sub.name as subject_name,c.name as class_name,se.name as section_name,st.name as creator_name')->from('homework h')
            ->join('subject sub', 'sub.id = h.subject_id', 'left')->join('class c', 'c.id = h.class_id', 'left')
            ->join('section se', 'se.id = h.section_id', 'left')->join('staff st', 'st.id = h.created_by', 'left')->where('h.id', $id)->get()->row_array();
        if (empty($h) || ($this->branch_id && $h['branch_id'] != $this->branch_id)) {
            $this->fail('Homework not found', 404);
        }
        if (!$this->is_staff()) {
            $d = $this->application_model->getStudentDetails($this->resolve_student_id());
            if (empty($d) || $d['class_id'] != $h['class_id'] || $d['section_id'] != $h['section_id']) {
                $this->fail('Homework not found', 404);
            }
            $sid = $this->resolve_student_id();
            $sub = $this->db->get_where('homework_submit', array('homework_id' => $id, 'student_id' => $sid))->row_array();
            if (!empty($sub)) {
                $sub['file_url'] = $sub['enc_name'] ? base_url('uploads/attachments/homework_submit/' . $sub['enc_name']) : null;
            }
            $h['submission'] = $sub;
            $h['evaluation'] = $this->db->get_where('homework_evaluation', array('homework_id' => $id, 'student_id' => $sid))->row_array();
        } else {
            $this->require_perm('homework', 'is_view');
        }
        $h['document_url'] = $this->doc_url($h);
        $this->ok($h);
    }

    public function create()
    {
        $this->require_staff();
        $this->require_perm('homework', 'is_add');
        $branch = $this->branch();
        foreach (array('class_id', 'section_id', 'subject_id', 'date_of_homework', 'date_of_submission', 'description') as $f) {
            if (trim((string) $this->input->post($f)) === '') {
                $this->fail("$f is required", 422);
            }
        }
        $row = array(
            'class_id' => (int) $this->input->post('class_id'), 'section_id' => (int) $this->input->post('section_id'),
            'session_id' => get_session_id(), 'subject_id' => (int) $this->input->post('subject_id'),
            'date_of_homework' => date('Y-m-d', strtotime($this->input->post('date_of_homework'))),
            'date_of_submission' => date('Y-m-d', strtotime($this->input->post('date_of_submission'))),
            'description' => $this->input->post('description'), 'created_by' => $this->user_id,
            'create_date' => date('Y-m-d'), 'status' => 0, 'sms_notification' => 0, 'branch_id' => $branch,
        );
        if (!empty($_FILES['attachment_file']['name'])) {
            $row['document'] = $_FILES['attachment_file']['name'];
        }
        $this->db->insert('homework', $row);
        $id = $this->db->insert_id();
        if (!empty($_FILES['attachment_file']['name'])) {
            $ext = strtolower(pathinfo($_FILES['attachment_file']['name'], PATHINFO_EXTENSION));
            $allowed = array_map('trim', explode(',', strtolower(get_global_setting('file_extension'))));
            if (in_array($ext, $allowed)) {
                move_uploaded_file($_FILES['attachment_file']['tmp_name'], FCPATH . 'uploads/attachments/homework/' . $id . '.' . $ext);
            } else {
                $this->db->update('homework', array('document' => ''), array('id' => $id));
            }
        }
        $this->ok(array('id' => $id), 'Homework created');
    }

    public function delete($id = 0)
    {
        $this->require_staff();
        $this->require_perm('homework', 'is_delete');
        $where = array('id' => (int) $id);
        if ($this->branch_id) {
            $where['branch_id'] = $this->branch_id;
        }
        $this->db->delete('homework', $where);
        $this->db->delete('homework_submit', array('homework_id' => (int) $id));
        $this->db->delete('homework_evaluation', array('homework_id' => (int) $id));
        $this->ok(null, 'Deleted');
    }

    public function submit()
    {
        if ($this->role_id != 7) {
            $this->fail('Only students can submit homework', 403);
        }
        $hid = (int) $this->input->post('homework_id');
        $h = $this->db->get_where('homework', array('id' => $hid))->row_array();
        $d = $this->application_model->getStudentDetails($this->user_id);
        if (empty($h) || empty($d) || $h['class_id'] != $d['class_id'] || $h['section_id'] != $d['section_id']) {
            $this->fail('Homework not found', 404);
        }
        $row = array('homework_id' => $hid, 'student_id' => $this->user_id, 'message' => (string) $this->input->post('message'), 'created_at' => date('Y-m-d H:i:s'));
        if (!empty($_FILES['attachment_file']['name'])) {
            $ext = strtolower(pathinfo($_FILES['attachment_file']['name'], PATHINFO_EXTENSION));
            $allowed = array_map('trim', explode(',', strtolower(get_global_setting('file_extension'))));
            if (!in_array($ext, $allowed)) {
                $this->fail('This file type is not allowed', 422);
            }
            $enc = md5(uniqid(mt_rand(), true)) . '.' . $ext;
            move_uploaded_file($_FILES['attachment_file']['tmp_name'], FCPATH . 'uploads/attachments/homework_submit/' . $enc);
            $row['enc_name'] = $enc;
            $row['file_name'] = $_FILES['attachment_file']['name'];
        }
        $exists = $this->db->get_where('homework_submit', array('homework_id' => $hid, 'student_id' => $this->user_id))->row();
        if ($exists) {
            $this->db->update('homework_submit', $row, array('id' => $exists->id));
        } else {
            $this->db->insert('homework_submit', $row);
        }
        $this->ok(null, 'Homework submitted');
    }

    public function evaluation($id = 0)
    {
        $this->require_staff();
        $this->require_perm('homework_evaluate', 'is_view');
        $this->load->model('homework_model');
        $rows = $this->homework_model->getEvaluate((int) $id);
        $out = array();
        foreach ($rows as $r) {
            $out[] = array(
                'student_id' => (int) $r['student_id'], 'name' => $r['fullname'], 'roll' => $r['roll'], 'register_no' => $r['register_no'],
                'evaluation_id' => $r['ev_id'], 'status' => $r['ev_status'], 'rank' => $r['rank'], 'remark' => $r['ev_remarks'],
                'message' => $r['message'], 'file_url' => $r['enc_name'] ? base_url('uploads/attachments/homework_submit/' . $r['enc_name']) : null,
            );
        }
        $this->ok($out);
    }

    public function evaluate()
    {
        $this->require_staff();
        $this->require_perm('homework_evaluate', 'is_add');
        $hid = (int) $this->input->post('homework_id');
        $items = $this->input->post('items');
        $date = date('Y-m-d', strtotime($this->input->post('date') ?: 'now'));
        if (!$hid || !is_array($items)) {
            $this->fail('homework_id and items are required', 422);
        }
        foreach ($items as $v) {
            $row = array('status' => isset($v['status']) ? $v['status'] : '', 'rank' => (int) (isset($v['rank']) ? $v['rank'] : 0), 'remark' => isset($v['remark']) ? $v['remark'] : '', 'date' => $date);
            if (empty($v['evaluation_id'])) {
                $row['homework_id'] = $hid;
                $row['student_id'] = (int) $v['student_id'];
                $this->db->insert('homework_evaluation', $row);
            } else {
                $this->db->update('homework_evaluation', $row, array('id' => (int) $v['evaluation_id']));
            }
        }
        $this->db->update('homework', array('evaluation_date' => $date, 'evaluated_by' => $this->user_id), array('id' => $hid));
        $this->ok(null, 'Evaluation saved');
    }
}
