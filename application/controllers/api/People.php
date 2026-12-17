<?php defined('BASEPATH') or exit('No direct script access allowed');
require_once APPPATH . 'core/Api_Controller.php';

/**
 * GET  /api/people/students?class_id=&section_id=&q=&page=
 * GET  /api/people/student/{id}
 * POST /api/people/student_status        (student_disable_authentication)
 * GET  /api/people/employees?role_id=&q=&page=
 * GET  /api/people/employee/{id}
 * GET  /api/people/parents?q=&page=
 * GET  /api/people/roles
 * GET  /api/people/categories | departments | designations
 */
class People extends Api_Controller
{
    public function students()
    {
        $this->require_staff();
        $this->require_perm('student', 'is_view');
        $classId = (int) $this->input->get('class_id');
        $sectionId = (int) $this->input->get('section_id');
        $q = trim((string) $this->input->get('q'));
        list($limit, $offset, $page) = $this->page_params();

        $this->db->start_cache();
        $this->db->from('enroll e')
            ->join('student s', 's.id = e.student_id', 'inner')
            ->join('login_credential l', 'l.user_id = s.id AND l.role = 7', 'left')
            ->join('class c', 'c.id = e.class_id', 'left')
            ->join('section se', 'se.id = e.section_id', 'left')
            ->where('e.session_id', get_session_id());
        if ($this->branch_id) {
            $this->db->where('e.branch_id', $this->branch_id);
        }
        if ($classId) {
            $this->db->where('e.class_id', $classId);
        }
        if ($sectionId) {
            $this->db->where('e.section_id', $sectionId);
        }
        if ($q !== '') {
            $this->db->group_start()->like('s.first_name', $q)->or_like('s.last_name', $q)->or_like('s.register_no', $q)->or_like('s.mobileno', $q)->group_end();
        }
        $this->db->stop_cache();
        $total = $this->db->count_all_results();
        $rows = $this->db->select("s.id, e.id as enroll_id, CONCAT_WS(' ', s.first_name, s.last_name) as name, s.register_no, s.gender, s.mobileno, s.email, s.photo, e.roll, e.class_id, e.section_id, c.name as class_name, se.name as section_name, l.active, l.username", false)
            ->order_by('c.name_numeric,e.section_id,e.roll', 'asc')->limit($limit, $offset)->get()->result_array();
        $this->db->flush_cache();
        foreach ($rows as &$r) {
            $r['photo'] = $this->img('student', $r['photo']);
        }
        $this->ok($rows, 'OK', array('meta' => array('total' => $total, 'page' => $page, 'limit' => $limit)));
    }

    public function student($id = 0)
    {
        $id = (int) $id;
        if ($this->is_staff()) {
            $this->require_perm('student', 'is_view');
        } elseif (!in_array($id, $this->my_student_ids())) {
            $this->fail('Student not found', 404);
        }
        $d = $this->application_model->getStudentDetails($id);
        if (empty($d)) {
            $this->fail('Student not found', 404);
        }
        if ($this->branch_id && $d['branch_id'] != $this->branch_id) {
            $this->fail('Student not found', 404);
        }
        $parent = $this->db->select('id,name,relation,father_name,mother_name,occupation,mobileno,email,address,photo')->get_where('parent', array('id' => $d['parent_id']))->row_array();
        if (!empty($parent)) {
            $parent['photo'] = $this->img('parent', $parent['photo']);
        }
        $login = $this->db->select('username,active')->get_where('login_credential', array('user_id' => $id, 'role' => 7))->row_array();
        $transport = null;
        if (!empty($d['route_id'])) {
            $transport = $this->db->select('r.name as route, v.vehicle_no, v.driver_name, v.driver_phone')->from('transport_route r')
                ->join('transport_vehicle v', 'v.id = ' . (int) $d['vehicle_id'], 'left')->where('r.id', $d['route_id'])->get()->row_array();
        }
        $hostel = null;
        if (!empty($d['hostel_id'])) {
            $hostel = $this->db->select('h.name as hostel, r.name as room')->from('hostel h')->join('hostel_room r', 'r.id = ' . (int) $d['room_id'], 'left')->where('h.id', $d['hostel_id'])->get()->row_array();
        }
        $out = array(
            'id' => (int) $d['id'], 'name' => trim($d['first_name'] . ' ' . $d['last_name']),
            'first_name' => $d['first_name'], 'last_name' => $d['last_name'], 'register_no' => $d['register_no'],
            'gender' => $d['gender'], 'birthday' => $d['birthday'], 'religion' => $d['religion'], 'blood_group' => $d['blood_group'],
            'mother_tongue' => $d['mother_tongue'], 'caste' => $d['caste'], 'category' => $d['category_name'],
            'mobileno' => $d['mobileno'], 'email' => $d['email'], 'admission_date' => $d['admission_date'],
            'current_address' => $d['current_address'], 'permanent_address' => $d['permanent_address'],
            'city' => $d['city'], 'state' => $d['state'], 'previous_details' => $d['previous_details'],
            'class_id' => $d['class_id'], 'class_name' => $d['class_name'], 'section_id' => $d['section_id'],
            'section_name' => $d['section_name'], 'roll' => $d['roll'], 'photo' => $this->img('student', $d['photo']),
            'parent' => $parent, 'login' => $this->is_staff() ? $login : null, 'transport' => $transport, 'hostel' => $hostel,
        );
        $this->ok($out);
    }

    /** enable / disable a student or parent login (same permission as web) */
    public function student_status()
    {
        $this->require_staff();
        $this->require_perm('student_disable_authentication', 'is_add');
        $id = (int) $this->input->post('user_id');
        $role = (int) $this->input->post('role');
        if (!in_array($role, array(6, 7))) {
            $this->fail('Invalid role', 422);
        }
        $active = $this->input->post('active') ? 1 : 0;
        $this->db->update('login_credential', array('active' => $active), array('user_id' => $id, 'role' => $role));
        $this->ok(null, 'Updated');
    }

    public function employees()
    {
        $this->require_staff();
        $this->require_perm('employee', 'is_view');
        $roleId = (int) $this->input->get('role_id');
        $q = trim((string) $this->input->get('q'));
        list($limit, $offset, $page) = $this->page_params();
        $this->db->start_cache();
        $this->db->from('staff s')
            ->join('login_credential l', 'l.user_id = s.id AND l.role NOT IN (6,7)', 'inner')
            ->join('roles r', 'r.id = l.role', 'left')
            ->join('staff_department d', 'd.id = s.department', 'left')
            ->join('staff_designation g', 'g.id = s.designation', 'left')
            ->where('l.role !=', 1);
        if ($this->branch_id) {
            $this->db->where('s.branch_id', $this->branch_id);
        }
        if ($roleId) {
            $this->db->where('l.role', $roleId);
        }
        if ($q !== '') {
            $this->db->group_start()->like('s.name', $q)->or_like('s.staff_id', $q)->or_like('s.mobileno', $q)->group_end();
        }
        $this->db->stop_cache();
        $total = $this->db->count_all_results();
        $rows = $this->db->select('s.id,s.staff_id,s.name,s.mobileno,s.email,s.photo,s.sex,l.role as role_id,l.active,r.name as role_name,d.name as department,g.name as designation')
            ->order_by('s.name', 'asc')->limit($limit, $offset)->get()->result_array();
        $this->db->flush_cache();
        foreach ($rows as &$r) {
            $r['photo'] = $this->img('staff', $r['photo']);
        }
        $this->ok($rows, 'OK', array('meta' => array('total' => $total, 'page' => $page, 'limit' => $limit)));
    }

    public function employee($id = 0)
    {
        $this->require_staff();
        $id = (int) $id;
        if ($id != $this->user_id) {
            $this->require_perm('employee', 'is_view');
        }
        $r = $this->db->select('s.*, l.role as role_id, l.username, l.active, ro.name as role_name, d.name as department_name, g.name as designation_name')
            ->from('staff s')->join('login_credential l', 'l.user_id = s.id AND l.role NOT IN (6,7)', 'inner')
            ->join('roles ro', 'ro.id = l.role', 'left')->join('staff_department d', 'd.id = s.department', 'left')
            ->join('staff_designation g', 'g.id = s.designation', 'left')->where('s.id', $id)->get()->row_array();
        if (empty($r) || ($this->branch_id && $r['branch_id'] != $this->branch_id)) {
            $this->fail('Employee not found', 404);
        }
        $r['photo'] = $this->img('staff', $r['photo']);
        $this->ok($r);
    }

    public function parents()
    {
        $this->require_staff();
        $this->require_perm('parent', 'is_view');
        $q = trim((string) $this->input->get('q'));
        list($limit, $offset, $page) = $this->page_params();
        $this->db->start_cache();
        $this->db->from('parent p')->join('login_credential l', 'l.user_id = p.id AND l.role = 6', 'left');
        if ($this->branch_id) {
            $this->db->where('p.branch_id', $this->branch_id);
        }
        if ($q !== '') {
            $this->db->group_start()->like('p.name', $q)->or_like('p.mobileno', $q)->or_like('p.father_name', $q)->group_end();
        }
        $this->db->stop_cache();
        $total = $this->db->count_all_results();
        $rows = $this->db->select('p.id,p.name,p.relation,p.mobileno,p.email,p.occupation,p.photo,l.active')->order_by('p.name')->limit($limit, $offset)->get()->result_array();
        $this->db->flush_cache();
        foreach ($rows as &$r) {
            $r['photo'] = $this->img('parent', $r['photo']);
            $r['children'] = $this->db->select("id, CONCAT_WS(' ', first_name, last_name) as name", false)->get_where('student', array('parent_id' => $r['id']))->result_array();
        }
        $this->ok($rows, 'OK', array('meta' => array('total' => $total, 'page' => $page, 'limit' => $limit)));
    }

    public function roles()
    {
        $this->require_staff();
        $this->ok($this->db->select('id,name,prefix')->where_not_in('id', array(1, 6, 7))->get('roles')->result_array());
    }

    public function categories()
    {
        $this->db->select('id,name')->from('student_category');
        if ($this->branch_id) {
            $this->db->where('branch_id', $this->branch_id);
        }
        $this->ok($this->db->get()->result_array());
    }

    public function departments()
    {
        $this->db->select('id,name')->from('staff_department');
        if ($this->branch_id) {
            $this->db->where('branch_id', $this->branch_id);
        }
        $this->ok($this->db->get()->result_array());
    }

    public function designations()
    {
        $this->db->select('id,name')->from('staff_designation');
        if ($this->branch_id) {
            $this->db->where('branch_id', $this->branch_id);
        }
        $this->ok($this->db->get()->result_array());
    }
}
