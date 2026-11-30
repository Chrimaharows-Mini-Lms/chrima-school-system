<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Lesson_plan_model extends MY_Model
{
    const REVIEWER_ROLES = array(1, 2);

    public function __construct()
    {
        parent::__construct();
        $this->ensureTable();
    }

    public function ensureTable()
    {
        $this->db->query("CREATE TABLE IF NOT EXISTS `lesson_plan` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `branch_id` int(11) NOT NULL DEFAULT 0,
            `session_id` int(11) NOT NULL DEFAULT 0,
            `teacher_id` int(11) NOT NULL,
            `class_id` int(11) NOT NULL,
            `section_id` int(11) NOT NULL,
            `subject_id` int(11) NOT NULL,
            `week_start` date NOT NULL,
            `week_end` date NOT NULL,
            `lang` varchar(2) NOT NULL DEFAULT 'en',
            `data` longtext DEFAULT NULL,
            `progress` longtext DEFAULT NULL,
            `status` varchar(20) NOT NULL DEFAULT 'draft' COMMENT 'draft, submitted, returned, approved',
            `admin_comment` text DEFAULT NULL,
            `submitted_at` datetime DEFAULT NULL,
            `reviewed_at` datetime DEFAULT NULL,
            `reviewed_by` int(11) DEFAULT NULL,
            `created_at` datetime NOT NULL,
            `updated_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_plan` (`teacher_id`,`class_id`,`section_id`,`subject_id`,`week_start`,`lang`),
            KEY `idx_week` (`week_start`),
            KEY `idx_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    // ------------------------------------------------------------ helpers
    /** Monday and Sunday of the week that contains $date (Y-m-d). */
    public function weekRange($date)
    {
        $ts = strtotime($date);
        if (!$ts) {
            $ts = time();
        }
        $dow = (int)date('N', $ts);
        $start = strtotime('-' . ($dow - 1) . ' days', $ts);
        $end = strtotime('+6 days', $start);
        return array(date('Y-m-d', $start), date('Y-m-d', $end));
    }

    public function isReviewer()
    {
        return in_array((int)loggedin_role_id(), self::REVIEWER_ROLES, true);
    }

    public function isTeacher()
    {
        return (int)loggedin_role_id() === 3;
    }

    /** Class/section/subject combinations the teacher may plan for. */
    public function teacherOptions($teacherID, $branchID)
    {
        $out = array();
        $sess = get_session_id();
        $add = function ($rows) use (&$out) {
            foreach ($rows as $r) {
                if (empty($r['subject_id'])) {
                    continue;
                }
                $key = $r['class_id'] . ':' . $r['section_id'] . ':' . $r['subject_id'];
                $out[$key] = array(
                    'class_id' => $r['class_id'], 'section_id' => $r['section_id'], 'subject_id' => $r['subject_id'],
                );
            }
        };
        // assigned through Subject Assign
        $add($this->db->select('class_id, section_id, subject_id')->where(array('teacher_id' => $teacherID, 'branch_id' => $branchID, 'session_id' => $sess))->get('subject_assign')->result_array());
        // scheduled in the class timetable
        $add($this->db->select('class_id, section_id, subject_id')->where(array('teacher_id' => $teacherID, 'session_id' => $sess))->where('subject_id !=', 0)->group_by(array('class_id', 'section_id', 'subject_id'))->get('timetable_class')->result_array());
        // class teacher: every subject of the section
        $ct = $this->db->select('class_id, section_id')->where(array('teacher_id' => $teacherID, 'branch_id' => $branchID, 'session_id' => $sess))->get('teacher_allocation')->result_array();
        foreach ($ct as $c) {
            $add($this->db->select('class_id, section_id, subject_id')->where(array('class_id' => $c['class_id'], 'section_id' => $c['section_id'], 'branch_id' => $branchID, 'session_id' => $sess))->group_by('subject_id')->get('subject_assign')->result_array());
        }
        foreach ($out as $k => $o) {
            $out[$k]['label'] = get_type_name_by_id('class', $o['class_id']) . ' - ' . get_type_name_by_id('section', $o['section_id']) . ' - ' . get_type_name_by_id('subject', $o['subject_id']);
        }
        uasort($out, function ($a, $b) {
            return strcmp($a['label'], $b['label']);
        });
        return $out;
    }

    public function teacherMayPlan($teacherID, $branchID, $classID, $sectionID, $subjectID)
    {
        $opts = $this->teacherOptions($teacherID, $branchID);
        return isset($opts[$classID . ':' . $sectionID . ':' . $subjectID]);
    }

    public function getPlan($id)
    {
        $r = $this->db->select('lp.*, st.name as teacher_name, st.branch_id as teacher_branch')
            ->from('lesson_plan as lp')->join('staff as st', 'st.id = lp.teacher_id', 'left')
            ->where('lp.id', $id)->get()->row_array();
        if (!empty($r)) {
            $r['form'] = json_decode((string)$r['data'], true);
            if (!is_array($r['form'])) {
                $r['form'] = array();
            }
            $r['prog'] = json_decode((string)$r['progress'], true);
            if (!is_array($r['prog'])) {
                $r['prog'] = array();
            }
        }
        return $r;
    }

    public function listPlans($filters)
    {
        $this->db->select('lp.*, st.name as teacher_name')
            ->from('lesson_plan as lp')->join('staff as st', 'st.id = lp.teacher_id', 'left');
        if (!empty($filters['teacher_id'])) {
            $this->db->where('lp.teacher_id', $filters['teacher_id']);
        }
        if (!empty($filters['branch_id'])) {
            $this->db->where('lp.branch_id', $filters['branch_id']);
        }
        if (!empty($filters['week_start'])) {
            $this->db->where('lp.week_start', $filters['week_start']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('lp.status', $filters['status']);
        }
        $this->db->where('lp.session_id', get_session_id());
        return $this->db->order_by('lp.week_start', 'DESC')->order_by('lp.id', 'DESC')->get()->result_array();
    }

    /** Admin users who review lesson plans for a branch. */
    public function reviewers($branchID)
    {
        $rows = $this->db->select('lc.user_id, lc.role, st.branch_id')
            ->from('login_credential as lc')->join('staff as st', 'st.id = lc.user_id', 'inner')
            ->where_in('lc.role', self::REVIEWER_ROLES)->where('lc.active', 1)->get()->result_array();
        $out = array();
        foreach ($rows as $r) {
            if ((int)$r['role'] === 1 || (int)$r['branch_id'] === (int)$branchID) {
                $out[] = array('role' => (int)$r['role'], 'id' => (int)$r['user_id']);
            }
        }
        return $out;
    }

    public function statusLabel($s)
    {
        $map = array('draft' => 'Draft', 'submitted' => 'Submitted for review', 'returned' => 'Returned for correction', 'approved' => 'Approved');
        return isset($map[$s]) ? $map[$s] : $s;
    }

    public function statusClass($s)
    {
        $map = array('draft' => 'default', 'submitted' => 'info', 'returned' => 'warning', 'approved' => 'success');
        return isset($map[$s]) ? $map[$s] : 'default';
    }

    // ------------------------------------------------------------ form definitions
    public function checkGroups($lang)
    {
        if ($lang !== 'am') {
            return array();
        }
        $other = 'ሌሎች';
        return array(
            'teacher' => array(
                'label' => 'የመምህር ተግባራት',
                'groups' => array(
                    't_intro' => array('መግቢያ', array('ያለፈውን ትምህርት መከለስ', 'ዋና ዋና ሃሳቦችን ማስታወስ', 'አዲስ ርዕስ ማስተዋወቅ')),
                    't_present' => array('የትምህርቱ አቀራረብ', array('የጋራ ውይይት', 'ጥያቄ', 'ሰርቶ ማሳየት (የተግባር ስራ)', 'ገለጻ', 'አጭር ማስታወሻ መስጠት')),
                    't_conclude' => array('ማጠቃለያ', array('የርዕሱን ዋና ሃሳብ በአጭሩ መድገም', 'ተማሪዎች ጥያቄ እንዲጠይቁ ማድረግ')),
                    't_eval' => array('ምዘና', array('የቤት ስራ', 'የክፍል ስራ', 'የቡድን ስራ')),
                ),
            ),
            'students' => array(
                'label' => 'የተማሪዎች ተግባር',
                'groups' => array(
                    's_intro' => array('መግቢያ', array('ያለፈውን ትምህርት መከለስ', 'ማዳመጥ', 'መመለስ')),
                    's_present' => array('የትምህርቱ አቀራረብ', array('ማዳመጥ', 'ማስታወሻ መጻፍ', 'ውይይት ማድረግ')),
                    's_conclude' => array('ማጠቃለያ', array('ጥያቄ መጠየቅ', 'ዋና ዋና ሃሳቦችን መግለጽ')),
                    's_eval' => array('ምዘና', array('ጥያቄዎችን መመለስ', 'የቤት ስራ መጻፍ', 'የክፍል ስራ መስራት')),
                ),
            ),
            'methods' => array(
                'label' => 'የማስተማር ስነ ዘዴ',
                'groups' => array(
                    'm_intro' => array('መግቢያ', array('ጥያቄና መልስ', 'ውይይት', 'ገለጻ', 'ሰርቶ ማሳየት (የተግባር ስራ)')),
                    'm_present' => array('የትምህርቱ አቀራረብ', array('ጥያቄና መልስ', 'ውይይት', 'ገለጻ', 'ሰርቶ ማሳየት (የተግባር ስራ)')),
                    'm_conclude' => array('ማጠቃለያ', array('ጥያቄና መልስ', 'ውይይት', 'ገለጻ', 'ሰርቶ ማሳየት (የተግባር ስራ)')),
                    'm_eval' => array('ምዘና', array('ጥያቄና መልስ', 'ውይይት', 'ገለጻ', 'ሰርቶ ማሳየት (የተግባር ስራ)')),
                ),
            ),
            'other_label' => $other,
        );
    }

    /** Clean the posted form data (strings trimmed, arrays kept, nothing executable). */
    public function cleanForm($f)
    {
        if (!is_array($f)) {
            return array();
        }
        $clean = function ($v) use (&$clean) {
            if (is_array($v)) {
                $o = array();
                foreach ($v as $k => $x) {
                    $o[$k] = $clean($x);
                }
                return $o;
            }
            return mb_substr(trim((string)$v), 0, 4000, 'UTF-8');
        };
        $f = $clean($f);
        if (isset($f['rows']) && is_array($f['rows'])) {
            $f['rows'] = array_values($f['rows']);
        }
        return $f;
    }
}
