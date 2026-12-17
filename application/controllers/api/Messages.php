<?php defined('BASEPATH') or exit('No direct script access allowed');
require_once APPPATH . 'core/Api_Controller.php';

/**
 * Internal messaging – same table layout as the web panel (sender / reciever = "roleId-userId")
 *
 * GET  /api/messages/inbox?page=
 * GET  /api/messages/sent?page=
 * GET  /api/messages/view/{id}
 * POST /api/messages/send     {role_id, receiver_id, subject, body}
 * POST /api/messages/reply    {message_id, body}
 * POST /api/messages/delete/{id}
 * GET  /api/messages/recipients?q=
 * GET  /api/messages/unread_count
 */
class Messages extends Api_Controller
{
    private function me_key()
    {
        return $this->role_id . '-' . $this->user_id;
    }

    private function resolve_name($key)
    {
        $p = explode('-', $key);
        if (count($p) != 2) {
            return array('name' => '', 'photo' => '');
        }
        $info = $this->application_model->getUserNameByRoleID((int) $p[0], (int) $p[1]);
        $folder = $p[0] == 7 ? 'student' : ($p[0] == 6 ? 'parent' : 'staff');
        return array('name' => $info['name'] ?? 'Unknown', 'photo' => $this->img($folder, $info['photo'] ?? ''));
    }

    private function box($column, $trash)
    {
        list($limit, $offset, $page) = $this->page_params(25);
        $rows = $this->db->select('id,subject,body,reciever,sender,read_status,reply_status,created_at,file_name')
            ->where($column, $this->me_key())->where($trash, 0)->order_by('id', 'desc')->limit($limit, $offset)->get('message')->result_array();
        foreach ($rows as &$r) {
            $other = $this->resolve_name($column == 'reciever' ? $r['sender'] : $r['reciever']);
            $r['other_name'] = $other['name'];
            $r['other_photo'] = $other['photo'];
            $r['preview'] = mb_substr(trim(strip_tags($r['body'])), 0, 120);
            unset($r['body']);
        }
        $this->ok($rows, 'OK', array('meta' => array('page' => $page, 'limit' => $limit)));
    }

    public function inbox()
    {
        $this->box('reciever', 'trash_inbox');
    }

    public function sent()
    {
        $this->box('sender', 'trash_sent');
    }

    public function unread_count()
    {
        $n = $this->db->where(array('reciever' => $this->me_key(), 'trash_inbox' => 0, 'read_status' => 0))->count_all_results('message');
        $this->ok(array('unread' => $n));
    }

    public function view($id = 0)
    {
        $m = $this->db->get_where('message', array('id' => (int) $id))->row_array();
        $me = $this->me_key();
        if (empty($m) || ($m['sender'] != $me && $m['reciever'] != $me)) {
            $this->fail('Message not found', 404);
        }
        if ($m['reciever'] == $me && !$m['read_status']) {
            $this->db->update('message', array('read_status' => 1), array('id' => $m['id']));
        }
        $m['sender_info'] = $this->resolve_name($m['sender']);
        $m['receiver_info'] = $this->resolve_name($m['reciever']);
        $m['file_url'] = $m['enc_name'] ? base_url('uploads/attachments/message/' . $m['enc_name']) : null;
        $replies = $this->db->get_where('message_reply', array('message_id' => $m['id']))->result_array();
        foreach ($replies as &$r) {
            $r['author'] = $this->resolve_name($r['identity']);
            $r['mine'] = $r['identity'] == $me;
        }
        $m['replies'] = $replies;
        $this->ok($m);
    }

    private function can_message($role, $uid)
    {
        if ($this->is_staff()) {
            return true;
        }
        // students / parents can only message staff
        return !in_array((int) $role, array(6, 7));
    }

    public function send()
    {
        $role = (int) $this->input->post('role_id');
        $uid = (int) $this->input->post('receiver_id');
        $subject = trim((string) $this->input->post('subject'));
        $body = trim((string) $this->input->post('body'));
        if (!$role || !$uid || $subject === '' || $body === '') {
            $this->fail('role_id, receiver_id, subject and body are required', 422);
        }
        if (!$this->can_message($role, $uid)) {
            $this->fail('You cannot send a message to this user', 403);
        }
        if (empty($this->application_model->getUserNameByRoleID($role, $uid))) {
            $this->fail('Receiver not found', 404);
        }
        $this->db->insert('message', array('body' => $body, 'subject' => $subject, 'sender' => $this->me_key(), 'reciever' => $role . '-' . $uid,
            'trash_sent' => 0, 'trash_inbox' => 0, 'fav_inbox' => 0, 'fav_sent' => 0, 'read_status' => 0, 'reply_status' => 0, 'created_at' => date('Y-m-d H:i:s')));
        $this->ok(array('id' => $this->db->insert_id()), 'Message sent');
    }

    public function reply()
    {
        $id = (int) $this->input->post('message_id');
        $body = trim((string) $this->input->post('body'));
        $m = $this->db->get_where('message', array('id' => $id))->row_array();
        $me = $this->me_key();
        if (empty($m) || ($m['sender'] != $me && $m['reciever'] != $me) || $body === '') {
            $this->fail('Message not found', 404);
        }
        $this->db->insert('message_reply', array('message_id' => $id, 'body' => $body, 'identity' => $me, 'created_at' => date('Y-m-d H:i:s')));
        $this->db->update('message', array('reply_status' => 1, 'read_status' => 0, 'trash_inbox' => 0, 'trash_sent' => 0), array('id' => $id));
        $this->ok(null, 'Reply sent');
    }

    public function delete($id = 0)
    {
        $m = $this->db->get_where('message', array('id' => (int) $id))->row_array();
        $me = $this->me_key();
        if (empty($m)) {
            $this->fail('Message not found', 404);
        }
        if ($m['sender'] == $me) {
            $this->db->update('message', array('trash_sent' => 1), array('id' => $m['id']));
        }
        if ($m['reciever'] == $me) {
            $this->db->update('message', array('trash_inbox' => 1), array('id' => $m['id']));
        }
        $this->ok(null, 'Deleted');
    }

    public function recipients()
    {
        $q = trim((string) $this->input->get('q'));
        $out = array();
        $this->db->select('s.id,s.name,l.role,r.name as role_name')->from('staff s')->join('login_credential l', 'l.user_id = s.id AND l.role NOT IN (6,7)', 'inner')
            ->join('roles r', 'r.id = l.role', 'left')->where('l.active', 1);
        if ($this->branch_id) {
            $this->db->where('s.branch_id', $this->branch_id);
        }
        if ($q !== '') {
            $this->db->like('s.name', $q);
        }
        foreach ($this->db->limit(40)->get()->result_array() as $r) {
            if ($r['role'] == 1 && !$this->is_staff()) {
                continue;
            }
            $out[] = array('role_id' => (int) $r['role'], 'user_id' => (int) $r['id'], 'name' => $r['name'], 'role_name' => $r['role_name']);
        }
        if ($this->is_staff()) {
            $this->db->select("s.id, CONCAT_WS(' ', s.first_name, s.last_name) as name", false)->from('student s')->join('enroll e', 'e.student_id = s.id')->where('e.session_id', get_session_id());
            if ($this->branch_id) {
                $this->db->where('e.branch_id', $this->branch_id);
            }
            if ($q !== '') {
                $this->db->group_start()->like('s.first_name', $q)->or_like('s.last_name', $q)->group_end();
            }
            foreach ($this->db->limit(30)->get()->result_array() as $r) {
                $out[] = array('role_id' => 7, 'user_id' => (int) $r['id'], 'name' => $r['name'], 'role_name' => 'Student');
            }
            $this->db->select('id,name')->from('parent');
            if ($this->branch_id) {
                $this->db->where('branch_id', $this->branch_id);
            }
            if ($q !== '') {
                $this->db->like('name', $q);
            }
            foreach ($this->db->limit(30)->get()->result_array() as $r) {
                $out[] = array('role_id' => 6, 'user_id' => (int) $r['id'], 'name' => $r['name'], 'role_name' => 'Parent');
            }
        }
        $this->ok($out);
    }
}
