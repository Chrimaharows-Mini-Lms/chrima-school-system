<?php defined('BASEPATH') or exit('No direct script access allowed');
require_once APPPATH . 'core/Api_Controller.php';

/**
 * POST /api/auth/login            (public)
 * GET  /api/auth/me
 * POST /api/auth/logout
 * POST /api/auth/change_password
 * POST /api/auth/forgot           (public)
 * GET  /api/auth/school           (public – used by the app to validate a school domain)
 * POST /api/auth/fcm_token
 */
class Auth extends Api_Controller
{
    protected $auth_required = false;
    const TOKEN_DAYS = 90;

    public function __construct()
    {
        parent::__construct();
    }

    /** public school information, also used as a "ping" for the selected domain */
    public function school()
    {
        $g = $this->db->get_where('global_settings', array('id' => 1))->row_array();
        $branches = $this->db->select('id,name,school_name,institution_code,currency,symbol')
            ->get_where('branch', array('status' => 1))->result_array();
        $this->ok(array(
            'institute_name' => $g['institute_name'],
            'institution_code' => $g['institution_code'],
            'address' => $g['address'],
            'mobileno' => $g['mobileno'],
            'email' => $g['institute_email'],
            'currency' => $g['currency'],
            'currency_symbol' => $g['currency_symbol'],
            'timezone' => $g['timezone'],
            'logo' => base_url('uploads/app_image/logo.png'),
            'logo_small' => base_url('uploads/app_image/logo-small.png'),
            'branches' => $branches,
            'api_version' => 1,
        ));
    }

    public function login()
    {
        if ($this->input->method() !== 'post') {
            $this->fail('POST required', 405);
        }
        $username = trim((string) $this->input->post('username'));
        $password = (string) $this->input->post('password');
        if ($username === '' || $password === '') {
            $this->fail('Username and password are required', 422);
        }
        $this->load->model('authentication_model');
        $cred = $this->authentication_model->login_credential($username, $password);
        if (!$cred) {
            $this->fail('Username or password is incorrect', 401);
        }
        if (!$cred->active) {
            $this->fail('Your account is inactive, contact the school', 403);
        }
        $info = $this->application_model->getUserNameByRoleID($cred->role, $cred->user_id);
        if (empty($info)) {
            $this->fail('Account is not enrolled in the current session', 403);
        }
        if ($cred->role != 1 && $this->db->table_exists('branch')) {
            $b = $this->db->select('status')->get_where('branch', array('id' => $info['branch_id']))->row();
            if (!empty($b) && $b->status == 0) {
                $this->fail('This school is inactive', 403);
            }
        }

        $plain = bin2hex(random_bytes(32));
        $this->db->insert('api_tokens', array(
            'login_credential_id' => $cred->id,
            'token_hash' => hash('sha256', $plain),
            'device_name' => substr((string) $this->input->post('device_name'), 0, 120),
            'fcm_token' => substr((string) $this->input->post('fcm_token'), 0, 255),
            'last_used' => date('Y-m-d H:i:s'),
            'expires_at' => date('Y-m-d H:i:s', strtotime('+' . self::TOKEN_DAYS . ' days')),
            'created_at' => date('Y-m-d H:i:s'),
        ));
        $this->db->update('login_credential', array('last_login' => date('Y-m-d H:i:s')), array('id' => $cred->id));

        $this->load_identity($cred->id, $cred->user_id, $cred->role, $cred->username);
        $this->ok(array('token' => $plain, 'profile' => $this->profile_payload()), 'Login successful');
    }

    public function me()
    {
        $this->authenticate();
        $this->ok($this->profile_payload());
    }

    public function logout()
    {
        $this->authenticate();
        $this->db->delete('api_tokens', array('token_hash' => hash('sha256', $this->bearer_token())));
        $this->ok(null, 'Logged out');
    }

    public function fcm_token()
    {
        $this->authenticate();
        $this->db->update('api_tokens', array('fcm_token' => substr((string) $this->input->post('fcm_token'), 0, 255)),
            array('token_hash' => hash('sha256', $this->bearer_token())));
        $this->ok();
    }

    public function change_password()
    {
        $this->authenticate();
        $old = (string) $this->input->post('current_password');
        $new = (string) $this->input->post('new_password');
        if (strlen($new) < 4) {
            $this->fail('New password must be at least 4 characters', 422);
        }
        $row = $this->db->get_where('login_credential', array('id' => $this->login_id))->row();
        if (!$this->app_lib->verify_password($old, $row->password)) {
            $this->fail('Current password is incorrect', 422);
        }
        $this->db->update('login_credential', array('password' => $this->app_lib->pass_hashed($new)), array('id' => $this->login_id));
        $this->ok(null, 'Password changed');
    }

    public function forgot()
    {
        $username = trim((string) $this->input->post('username'));
        if ($username === '') {
            $this->fail('Username is required', 422);
        }
        $this->load->model('authentication_model');
        $sent = $this->authentication_model->lose_password($username);
        if (!$sent) {
            $this->fail('Username not found', 404);
        }
        $this->ok(null, 'A password reset link was sent to your registered email');
    }

    /* ------------------------------------------------------------------ */
    protected function profile_payload()
    {
        // permissions -----------------------------------------------------
        $perms = array();
        if ($this->role_id == 1) {
            $rows = $this->db->select('prefix')->get('permission')->result_array();
            foreach ($rows as $r) {
                $perms[$r['prefix']] = array('view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 1);
            }
        } else {
            foreach (get_staff_permissions($this->role_id) as $p) {
                $perms[$p->permission_prefix] = array(
                    'view' => (int) $p->is_view, 'add' => (int) $p->is_add,
                    'edit' => (int) $p->is_edit, 'delete' => (int) $p->is_delete,
                );
            }
        }
        // enabled modules (per branch) ------------------------------------
        $modules = array();
        $mods = $this->db->select('id,prefix')->get('permission_modules')->result_array();
        foreach ($mods as $m) {
            $enabled = 1;
            if ($this->role_id != 1 && $this->branch_id) {
                $r = $this->db->select('isEnabled')->get_where('modules_manage', array('modules_id' => $m['id'], 'branch_id' => $this->branch_id))->row();
                if (!empty($r)) {
                    $enabled = (int) $r->isEnabled;
                }
            }
            $modules[$m['prefix']] = $enabled;
        }
        // role name ----------------------------------------------------------
        $role = $this->db->select('name,prefix')->get_where('roles', array('id' => $this->role_id))->row_array();

        $out = $this->me;
        $out['photo'] = $this->img($this->role_id == 7 ? 'student' : ($this->role_id == 6 ? 'parent' : 'staff'), $this->me['photo']);
        $out['role_name'] = $role['name'];
        $out['role_prefix'] = $role['prefix'];
        $out['user_type'] = $this->user_type();
        $out['permissions'] = (object) $perms;
        $out['modules'] = (object) $modules;
        $out['session_id'] = $this->school_session_id;

        $g = $this->db->get_where('global_settings', array('id' => 1))->row_array();
        $out['school'] = array(
            'name' => $g['institute_name'],
            'currency' => $g['currency'],
            'currency_symbol' => $g['currency_symbol'],
            'date_format' => $g['date_format'],
        );
        if ($this->branch_id) {
            $b = $this->db->get_where('branch', array('id' => $this->branch_id))->row_array();
            if (!empty($b)) {
                $out['school']['name'] = $b['school_name'];
                $out['school']['currency'] = $b['currency'];
                $out['school']['currency_symbol'] = $b['symbol'];
                $out['school']['weekends'] = $b['weekends'];
            }
        }
        if ($this->role_id == 1) {
            $out['branches'] = $this->db->select('id,name,school_name')->get_where('branch', array('status' => 1))->result_array();
        }
        // students (student itself / parent's children) ------------------------
        if (in_array($this->role_id, array(6, 7))) {
            $out['students'] = $this->students_for_account();
        }
        return $out;
    }

    private function students_for_account()
    {
        $ids = $this->my_student_ids();
        $list = array();
        foreach ($ids as $id) {
            $d = $this->application_model->getStudentDetails($id);
            if (empty($d)) {
                continue;
            }
            $list[] = array(
                'id' => (int) $d['id'],
                'name' => trim($d['first_name'] . ' ' . $d['last_name']),
                'register_no' => $d['register_no'],
                'class_id' => $d['class_id'],
                'class_name' => $d['class_name'],
                'section_id' => $d['section_id'],
                'section_name' => $d['section_name'],
                'roll' => $d['roll'],
                'enroll_id' => $d['enrollid'],
                'branch_id' => $d['branch_id'],
                'photo' => $this->img('student', $d['photo']),
            );
        }
        return $list;
    }
}
