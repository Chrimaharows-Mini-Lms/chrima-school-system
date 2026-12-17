<?php defined('BASEPATH') or exit('No direct script access allowed');
require_once APPPATH . 'core/Api_Controller.php';

/**
 * Leave applications – status: 1 pending, 2 approved, 3 rejected
 *
 * GET  /api/leave/categories
 * GET  /api/leave/mine
 * POST /api/leave/apply      {category_id, start_date, end_date, reason}  (+ optional multipart attachment)
 * POST /api/leave/cancel/{id}                      (only while pending)
 * GET  /api/leave/requests?status=&page=           perm leave_manage / leave_request (view)
 * POST /api/leave/update_status {id, status, comments}   perm leave_manage (add)
 */
class Leave extends Api_Controller
{
    public function categories()
    {
        $this->db->select('id,name,days')->from('leave_category')->where('role_id', $this->role_id);
        if ($this->branch_id) {
            $this->db->where('branch_id', $this->branch_id);
        }
        $this->ok($this->db->get()->result_array());
    }

    public function mine()
    {
        $rows = $this->db->select('l.id,l.reason,l.start_date,l.end_date,l.leave_days,l.status,l.apply_date,l.comments,c.name as category_name')
            ->from('leave_application l')->join('leave_category c', 'c.id = l.category_id', 'left')
            ->where(array('l.user_id' => $this->user_id, 'l.role_id' => $this->role_id))->order_by('l.id', 'desc')->limit(100)->get()->result_array();
        $this->ok($rows);
    }

    public function apply()
    {
        $cat = (int) $this->input->post('category_id');
        $start = strtotime($this->input->post('start_date'));
        $end = strtotime($this->input->post('end_date'));
        $reason = trim((string) $this->input->post('reason'));
        if (!$cat || !$start || !$end || $reason === '') {
            $this->fail('category_id, start_date, end_date and reason are required', 422);
        }
        if ($end < $start) {
            $this->fail('End date must be after start date', 422);
        }
        $days = (int) round(($end - $start) / 86400) + 1;
        $category = $this->db->get_where('leave_category', array('id' => $cat, 'role_id' => $this->role_id))->row_array();
        if (empty($category)) {
            $this->fail('Invalid leave category', 422);
        }
        $row = array('user_id' => $this->user_id, 'role_id' => $this->role_id, 'category_id' => $cat, 'reason' => $reason,
            'start_date' => date('Y-m-d', $start), 'end_date' => date('Y-m-d', $end), 'leave_days' => $days, 'status' => 1,
            'apply_date' => date('Y-m-d H:i:s'), 'session_id' => get_session_id(), 'branch_id' => $this->branch_id);
        if (!empty($_FILES['attachment']['name'])) {
            $ext = strtolower(pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION));
            $allowed = array_map('trim', explode(',', strtolower(get_global_setting('file_extension'))));
            if (in_array($ext, $allowed)) {
                $enc = md5(uniqid(mt_rand(), true)) . '.' . $ext;
                move_uploaded_file($_FILES['attachment']['tmp_name'], FCPATH . 'uploads/attachments/leave/' . $enc);
                $row['orig_file_name'] = $_FILES['attachment']['name'];
                $row['enc_file_name'] = $enc;
            }
        }
        $this->db->insert('leave_application', $row);
        $this->ok(array('id' => $this->db->insert_id()), 'Leave request submitted');
    }

    public function cancel($id = 0)
    {
        $this->db->delete('leave_application', array('id' => (int) $id, 'user_id' => $this->user_id, 'role_id' => $this->role_id, 'status' => 1));
        $this->ok(null, 'Cancelled');
    }

    private function manage_access($action)
    {
        $this->require_staff();
        if (!$this->can('leave_manage', $action) && !$this->can('leave_request', $action)) {
            $this->fail('You do not have permission to perform this action', 403);
        }
    }

    public function requests()
    {
        $this->manage_access('is_view');
        list($limit, $offset, $page) = $this->page_params();
        $this->db->from('leave_application l')->join('leave_category c', 'c.id = l.category_id', 'left')->where('l.session_id', get_session_id());
        if ($this->branch_id) {
            $this->db->where('l.branch_id', $this->branch_id);
        }
        if ((int) $this->input->get('status')) {
            $this->db->where('l.status', (int) $this->input->get('status'));
        }
        $rows = $this->db->select('l.*, c.name as category_name')->order_by('l.id', 'desc')->limit($limit, $offset)->get()->result_array();
        foreach ($rows as &$r) {
            $info = $this->application_model->getUserNameByRoleID($r['role_id'], $r['user_id']);
            $r['applicant'] = $info['name'] ?? '';
            $role = $this->db->select('name')->get_where('roles', array('id' => $r['role_id']))->row();
            $r['applicant_role'] = $role ? $role->name : '';
            $r['file_url'] = !empty($r['enc_file_name']) ? base_url('uploads/attachments/leave/' . $r['enc_file_name']) : null;
        }
        $this->ok($rows, 'OK', array('meta' => array('page' => $page, 'limit' => $limit)));
    }

    public function update_status()
    {
        $this->manage_access('is_add');
        $status = (int) $this->input->post('status');
        if (!in_array($status, array(1, 2, 3))) {
            $this->fail('Invalid status', 422);
        }
        $where = array('id' => (int) $this->input->post('id'));
        if ($this->branch_id) {
            $where['branch_id'] = $this->branch_id;
        }
        $this->db->update('leave_application', array('status' => $status, 'comments' => (string) $this->input->post('comments'), 'approved_by' => $this->user_id), $where);
        $this->ok(null, 'Updated');
    }
}
