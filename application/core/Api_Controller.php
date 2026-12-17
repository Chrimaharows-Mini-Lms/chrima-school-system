<?php defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Base class for every mobile-app API controller (Zohar Tech).
 *
 * - JSON in / JSON out  ({status, message, data})
 * - Bearer token authentication (table api_tokens)
 * - Rebuilds the same "logged in" context the web panel keeps in the session,
 *   so existing helpers (get_permission, get_session_id, get_loggedin_branch_id ...)
 *   and existing models keep working unchanged.
 */
class Api_Controller extends CI_Controller
{
    protected $auth_required = true;
    protected $me = array();
    protected $role_id = 0;
    protected $branch_id = 0;
    protected $school_session_id = 0;
    protected $login_id = 0;
    protected $user_id = 0;

    public function __construct()
    {
        parent::__construct();
        $this->send_cors();
        if (strtolower($this->input->method()) === 'options') {
            http_response_code(204);
            exit;
        }
        $this->merge_json_body();
        if ($this->config->item('installed') == false) {
            $this->fail('System is not installed', 503);
        }
        $cfg = $this->db->get_where('global_settings', array('id' => 1))->row_array();
        if (!empty($cfg['timezone'])) {
            date_default_timezone_set($cfg['timezone']);
        }
        $this->school_session_id = $cfg['session_id'];
        $_SESSION['set_session_id'] = $cfg['session_id'];
        $_SESSION['set_lang'] = $cfg['translation'];
        if ($this->auth_required) {
            $this->authenticate();
        }
    }

    /* ------------------------------------------------------------------ */
    /* auth                                                                */
    /* ------------------------------------------------------------------ */
    protected function bearer_token()
    {
        $h = $this->input->get_request_header('Authorization', true);
        if (empty($h) && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $h = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }
        if (!empty($h) && preg_match('/Bearer\s+(\S+)/i', $h, $m)) {
            return $m[1];
        }
        // fallback for servers that strip the Authorization header
        $x = $this->input->get_request_header('X-Auth-Token', true);
        return !empty($x) ? $x : '';
    }

    protected function authenticate()
    {
        $token = $this->bearer_token();
        if ($token === '') {
            $this->fail('Unauthorized', 401);
        }
        $row = $this->db->select('t.id as token_id, t.expires_at, l.id as login_id, l.user_id, l.role, l.username, l.active')
            ->from('api_tokens t')
            ->join('login_credential l', 'l.id = t.login_credential_id', 'inner')
            ->where('t.token_hash', hash('sha256', $token))
            ->get()->row_array();
        if (empty($row) || $row['active'] != 1 || strtotime($row['expires_at']) < time()) {
            $this->fail('Session expired, please login again', 401);
        }
        $this->db->update('api_tokens', array('last_used' => date('Y-m-d H:i:s')), array('id' => $row['token_id']));
        $this->load_identity($row['login_id'], $row['user_id'], $row['role'], $row['username']);
    }

    /** Builds $this->me and the emulated web session for a login_credential row */
    protected function load_identity($loginId, $userId, $role, $username)
    {
        $row = array('username' => $username);
        $this->role_id = (int) $role;
        $this->login_id = (int) $loginId;
        $this->user_id = (int) $userId;
        $info = $this->application_model->getUserNameByRoleID($this->role_id, $this->user_id);
        if (empty($info)) {
            $this->fail('Account not found', 401);
        }
        $branch = $info['branch_id'];
        if ($this->role_id == 1) {
            $branch = $this->input->get_post('branch_id');
            $_POST['branch_id'] = $branch; // application_model->get_branch_id() reads POST for super admin
        }
        $this->branch_id = (int) $branch;
        $this->me = array(
            'login_id' => $this->login_id,
            'user_id' => $this->user_id,
            'role_id' => $this->role_id,
            'username' => $row['username'],
            'name' => $info['name'],
            'email' => $info['email'],
            'mobileno' => isset($info['mobileno']) ? $info['mobileno'] : '',
            'photo' => $info['photo'],
            'branch_id' => $this->branch_id,
        );
        $_SESSION['name'] = $info['name'];
        $_SESSION['logger_photo'] = $info['photo'];
        $_SESSION['loggedin_branch'] = $this->branch_id;
        $_SESSION['loggedin_id'] = $this->login_id;
        $_SESSION['loggedin_userid'] = $this->user_id;
        $_SESSION['loggedin_role_id'] = $this->role_id;
        $_SESSION['loggedin_type'] = $this->user_type();
        $_SESSION['loggedin'] = true;
    }

    protected function user_type()
    {
        return $this->role_id == 6 ? 'parent' : ($this->role_id == 7 ? 'student' : 'staff');
    }

    protected function is_staff()
    {
        return !in_array($this->role_id, array(6, 7));
    }

    /** Same rule as the web panel: super admin can do everything */
    protected function can($prefix, $action = 'is_view')
    {
        return (bool) get_permission($prefix, $action);
    }

    protected function require_perm($prefix, $action = 'is_view')
    {
        if (!$this->can($prefix, $action)) {
            $this->fail('You do not have permission to perform this action', 403);
        }
    }

    protected function require_staff()
    {
        if (!$this->is_staff()) {
            $this->fail('Not allowed for this account type', 403);
        }
    }

    /** Branch used for queries (required for super admin) */
    protected function branch()
    {
        if (empty($this->branch_id)) {
            $this->fail('branch_id is required', 422);
        }
        return $this->branch_id;
    }

    /** student ids the current account may access (student => self, parent => children) */
    protected function my_student_ids()
    {
        if ($this->role_id == 7) {
            return array($this->user_id);
        }
        if ($this->role_id == 6) {
            $rows = $this->db->select('id')->get_where('student', array('parent_id' => $this->user_id))->result_array();
            return array_map('intval', array_column($rows, 'id'));
        }
        return array();
    }

    /** resolves student_id for student / parent accounts with ownership check */
    protected function resolve_student_id()
    {
        $ids = $this->my_student_ids();
        $sid = (int) $this->input->get_post('student_id');
        if ($this->role_id == 7) {
            return $this->user_id;
        }
        if ($this->role_id == 6) {
            if (!$sid && count($ids) > 0) {
                $sid = $ids[0];
            }
            if (!in_array($sid, $ids)) {
                $this->fail('Student not found', 404);
            }
            return $sid;
        }
        return $sid;
    }

    protected function fee_totals($studentId)
    {
        $sid = get_session_id();
        $total = $this->db->query("SELECT IFNULL(SUM(IF(ft.system=1, fa.prev_due, gd.amount)),0) total FROM fee_allocation fa
            LEFT JOIN fee_groups_details gd ON gd.fee_groups_id = fa.group_id LEFT JOIN fees_type ft ON ft.id = gd.fee_type_id
            WHERE fa.student_id = ? AND fa.session_id = ?", array($studentId, $sid))->row()->total;
        $paid = $this->db->query("SELECT IFNULL(SUM(h.amount),0) paid, IFNULL(SUM(h.discount),0) disc, IFNULL(SUM(h.fine),0) fine FROM fee_payment_history h
            INNER JOIN fee_allocation fa ON fa.id = h.allocation_id WHERE fa.student_id = ? AND fa.session_id = ?", array($studentId, $sid))->row_array();
        return array(
            'total' => (float) $total, 'paid' => (float) $paid['paid'], 'discount' => (float) $paid['disc'],
            'fine' => (float) $paid['fine'], 'balance' => (float) ($total - $paid['paid'] - $paid['disc']),
        );
    }

    /* ------------------------------------------------------------------ */
    /* helpers                                                             */
    /* ------------------------------------------------------------------ */
    protected function img($folder, $file)
    {
        return get_image_url($folder, $file);
    }

    protected function page_params($defaultLimit = 30)
    {
        $page = max(1, (int) $this->input->get('page'));
        $limit = min(200, max(1, (int) ($this->input->get('limit') ?: $defaultLimit)));
        return array($limit, ($page - 1) * $limit, $page);
    }

    protected function merge_json_body()
    {
        $ct = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';
        if (stripos($ct, 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            $arr = json_decode($raw, true);
            if (is_array($arr)) {
                $_POST = array_merge($_POST, $arr);
            }
        }
    }

    protected function send_cors()
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Headers: Authorization, X-Auth-Token, Content-Type, Accept');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    }

    protected function ok($data = null, $message = 'OK', $extra = array())
    {
        $this->respond(array_merge(array('status' => true, 'message' => $message, 'data' => $data), $extra), 200);
    }

    protected function fail($message, $code = 400, $errors = null)
    {
        $out = array('status' => false, 'message' => $message, 'data' => null);
        if ($errors !== null) {
            $out['errors'] = $errors;
        }
        $this->respond($out, $code);
    }

    private function respond($payload, $code)
    {
        // API calls are stateless: do not leave one session row per request in the DB
        try {
            if (isset($this->session) && session_status() === PHP_SESSION_ACTIVE) {
                $this->session->sess_destroy();
            }
        } catch (Exception $e) {
        }
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        exit;
    }
}
