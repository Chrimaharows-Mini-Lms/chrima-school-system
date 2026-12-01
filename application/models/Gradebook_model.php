<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Gradebook_model extends MY_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->ensureIndexes();
    }

    /**
     * The core tables below ship without indexes, which makes every lookup scan the whole table
     * (very slow on a production database). Create them once; a flag file prevents re-checking.
     */
    private function ensureIndexes()
    {
        $flag = APPPATH . 'cache/gradebook_indexes_v1.flag';
        if (is_file($flag)) {
            return;
        }
        $wanted = array(
            'mark' => array(
                'idx_mark_lookup' => '(`exam_id`,`class_id`,`section_id`,`subject_id`,`session_id`)',
                'idx_mark_student' => '(`student_id`,`exam_id`)',
            ),
            'timetable_exam' => array(
                'idx_te_lookup' => '(`exam_id`,`class_id`,`section_id`,`subject_id`)',
                'idx_te_class' => '(`branch_id`,`session_id`,`class_id`,`section_id`)',
            ),
            'enroll' => array(
                'idx_enroll_class' => '(`branch_id`,`session_id`,`class_id`,`section_id`)',
                'idx_enroll_student' => '(`student_id`)',
            ),
            'subject_assign' => array(
                'idx_sa_class' => '(`branch_id`,`session_id`,`class_id`,`section_id`)',
                'idx_sa_teacher' => '(`teacher_id`)',
            ),
            'timetable_class' => array(
                'idx_tc_teacher' => '(`teacher_id`,`session_id`)',
                'idx_tc_class' => '(`class_id`,`section_id`,`session_id`)',
            ),
        );
        $ok = true;
        foreach ($wanted as $table => $indexes) {
            if (!$this->db->table_exists($table)) {
                continue;
            }
            foreach ($indexes as $name => $cols) {
                $exists = $this->db->query('SHOW INDEX FROM `' . $table . '` WHERE Key_name = ' . $this->db->escape($name))->num_rows() > 0;
                if (!$exists) {
                    $res = @$this->db->query('ALTER TABLE `' . $table . '` ADD INDEX `' . $name . '` ' . $cols);
                    if (!$res) {
                        $ok = false;
                    }
                }
            }
        }
        if ($ok) {
            @file_put_contents($flag, date('c'));
        }
    }

    public function teacherCanGrade($teacherID, $classID, $sectionID, $subjectID, $branchID)
    {
        $this->db->from('subject_assign');
        $this->db->where(array(
            'teacher_id' => $teacherID,
            'class_id' => $classID,
            'section_id' => $sectionID,
            'subject_id' => $subjectID,
            'branch_id' => $branchID,
            'session_id' => get_session_id(),
        ));
        return $this->db->count_all_results() > 0;
    }

    public function getTeacherSubjects($teacherID, $branchID)
    {
        $this->db->select('sa.class_id, sa.section_id, sa.subject_id, c.name as class_name, se.name as section_name, s.name as subject_name');
        $this->db->from('subject_assign as sa');
        $this->db->join('class as c', 'c.id = sa.class_id', 'inner');
        $this->db->join('section as se', 'se.id = sa.section_id', 'inner');
        $this->db->join('subject as s', 's.id = sa.subject_id', 'inner');
        $this->db->where('sa.teacher_id', $teacherID);
        $this->db->where('sa.branch_id', $branchID);
        $this->db->where('sa.session_id', get_session_id());
        $this->db->group_by(array('sa.class_id', 'sa.section_id', 'sa.subject_id'));
        $this->db->order_by('c.name', 'ASC');
        return $this->db->get()->result_array();
    }

    public function getTerms($sessionID = null, $activeOnly = true)
    {
        $sessionID = $sessionID ?: get_session_id();
        $this->db->where('session_id', $sessionID);
        $this->db->where('branch_id', 0);
        if ($activeOnly) {
            $this->db->where('is_active', 1);
        }
        return $this->db->order_by('term_order', 'ASC')->get('gradebook_term')->result_array();
    }

    public function getTerm($termID)
    {
        return $this->db->where(array('id' => $termID, 'session_id' => get_session_id(), 'branch_id' => 0))
            ->get('gradebook_term')->row_array();
    }

    public function saveTerms($names, $createdBy)
    {
        $clean = array();
        foreach ((array)$names as $name) {
            $name = trim((string)$name);
            if ($name !== '') {
                $clean[] = $name;
            }
        }
        if (empty($clean)) {
            return false;
        }

        $this->db->trans_start();
        $existing = $this->getTerms(get_session_id(), false);
        $existingByOrder = array();
        foreach ($existing as $row) {
            $existingByOrder[(int)$row['term_order']] = $row;
        }

        foreach ($clean as $index => $name) {
            $order = $index + 1;
            if (isset($existingByOrder[$order])) {
                $this->db->where('id', $existingByOrder[$order]['id'])->update('gradebook_term', array(
                    'name' => $name,
                    'is_active' => 1,
                ));
            } else {
                $this->db->insert('gradebook_term', array(
                    'session_id' => get_session_id(),
                    'branch_id' => 0,
                    'name' => $name,
                    'term_order' => $order,
                    'is_active' => 1,
                    'created_by' => $createdBy,
                ));
            }
        }

        if (count($existing) > count($clean)) {
            $keep = range(1, count($clean));
            $this->db->where('session_id', get_session_id())->where('branch_id', 0)
                ->where_not_in('term_order', $keep)->update('gradebook_term', array('is_active' => 0));
        }
        $this->db->trans_complete();
        return $this->db->trans_status();
    }

    public function getOrCreateScheme($branchID, $classID, $sectionID, $subjectID, $createdBy, $termID = null)
    {
        $termID = $termID ? (int)$termID : null;
        $where = array(
            'branch_id' => $branchID,
            'session_id' => get_session_id(),
            'term_id' => $termID,
            'class_id' => $classID,
            'section_id' => $sectionID,
            'subject_id' => $subjectID,
        );
        $scheme = $this->db->where($where)->get('gradebook_scheme')->row_array();
        if (!empty($scheme)) {
            return $scheme;
        }

        $this->db->insert('gradebook_scheme', $where + array(
            'total_mark' => 100,
            'created_by' => $createdBy,
        ));
        $id = $this->db->insert_id();
        return $this->db->get_where('gradebook_scheme', array('id' => $id))->row_array();
    }

    public function syncExamComponents($scheme)
    {
        $this->db->select('te.id as timetable_id, te.exam_id, te.mark_distribution, e.name as exam_name, e.gradebook_weight');
        $this->db->from('timetable_exam as te');
        $this->db->join('exam as e', 'e.id = te.exam_id', 'inner');
        $this->db->join('exam_term as et', 'et.id = e.term_id', 'left');
        $this->db->join('gradebook_term as gt', "gt.session_id = e.session_id AND gt.branch_id = 0 AND gt.name = et.name", 'left', false);
        $this->db->where('te.branch_id', $scheme['branch_id']);
        $this->db->where('te.session_id', $scheme['session_id']);
        $this->db->where('te.class_id', $scheme['class_id']);
        $this->db->where('te.section_id', $scheme['section_id']);
        $this->db->where('te.subject_id', $scheme['subject_id']);
        if (!empty($scheme['term_id'])) {
            $this->db->group_start();
            $this->db->where('e.grading_term_id', $scheme['term_id']);
            $this->db->or_group_start();
            $this->db->where('e.grading_term_id IS NULL', null, false);
            $this->db->where('gt.id', $scheme['term_id']);
            $this->db->group_end();
            $this->db->group_end();
        }
        $this->db->order_by('te.exam_date', 'ASC');
        $rows = $this->db->get()->result_array();

        $sort = 1;
        foreach ($rows as $row) {
            $distribution = json_decode($row['mark_distribution'], true);
            $maxMark = 0;
            if (is_array($distribution)) {
                foreach ($distribution as $assessment) {
                    if (is_array($assessment) && isset($assessment['full_mark']) && is_numeric($assessment['full_mark'])) {
                        $maxMark += (float)$assessment['full_mark'];
                    }
                }
            }
            // Use the exam's explicit percentage when configured. For older exams without
            // a weight, preserve the previous behavior by using the raw full-mark total.
            if (isset($row['gradebook_weight']) && $row['gradebook_weight'] !== null && (float)$row['gradebook_weight'] > 0) {
                $maxMark = (float)$row['gradebook_weight'];
            }
            if ($maxMark <= 0) {
                continue;
            }
            $existing = $this->db->where(array('scheme_id' => $scheme['id'], 'exam_id' => $row['exam_id']))
                ->get('gradebook_component')->row_array();
            $component = array(
                'scheme_id' => $scheme['id'],
                'name' => $row['exam_name'],
                'component_type' => 'exam',
                'exam_id' => $row['exam_id'],
                'max_mark' => $maxMark,
                'sort_order' => $sort++,
                'created_by' => $scheme['created_by'],
            );
            if ($existing) {
                $this->db->where('id', $existing['id'])->update('gradebook_component', $component);
            } else {
                $this->db->insert('gradebook_component', $component);
            }
        }
        return $this->getComponents($scheme['id']);
    }

    public function getComponents($schemeID)
    {
        return $this->db->where('scheme_id', $schemeID)
            ->order_by('component_type', 'ASC')->order_by('sort_order', 'ASC')->order_by('id', 'ASC')
            ->get('gradebook_component')->result_array();
    }

    public function getComponent($id, $schemeID)
    {
        return $this->db->where(array('id' => $id, 'scheme_id' => $schemeID))
            ->get('gradebook_component')->row_array();
    }

    public function getComponentTotal($schemeID)
    {
        $row = $this->db->select_sum('max_mark')->where('scheme_id', $schemeID)->get('gradebook_component')->row_array();
        return (float)($row['max_mark'] ?: 0);
    }

    public function addTeacherComponent($schemeID, $name, $maxMark, $createdBy)
    {
        return $this->db->insert('gradebook_component', array(
            'scheme_id' => $schemeID, 'name' => $name, 'component_type' => 'teacher',
            'exam_id' => null, 'max_mark' => $maxMark, 'sort_order' => 999, 'created_by' => $createdBy,
        ));
    }

    public function deleteTeacherComponent($componentID, $schemeID)
    {
        $component = $this->getComponent($componentID, $schemeID);
        if (empty($component) || $component['component_type'] !== 'teacher') return false;
        $this->db->where('component_id', $componentID)->delete('gradebook_mark');
        $this->db->where(array('id' => $componentID, 'scheme_id' => $schemeID))->delete('gradebook_component');
        return true;
    }

    public function getStudents($branchID, $classID, $sectionID, $sort = 'roll')
    {
        $this->db->select('e.student_id, e.roll, s.first_name, s.last_name, s.register_no')
            ->from('enroll as e')->join('student as s', 's.id = e.student_id', 'inner')
            ->where('e.branch_id', $branchID)->where('e.session_id', get_session_id())
            ->where('e.class_id', $classID)->where('e.section_id', $sectionID);
        if ($sort === 'name_asc' || $sort === 'name_desc') {
            $dir = ($sort === 'name_asc') ? 'ASC' : 'DESC';
            $this->db->order_by('s.first_name', $dir)->order_by('s.last_name', $dir);
        } elseif ($sort === 'roll_desc') {
            $this->db->order_by('e.roll', 'DESC');
        } elseif ($sort === 'reg_asc') {
            $this->db->order_by('s.register_no', 'ASC');
        } else {
            $this->db->order_by('e.roll', 'ASC');
        }
        return $this->db->get()->result_array();
    }

    public function getTeacherMarks($schemeID)
    {
        $rows = $this->db->select('gm.component_id, gm.student_id, gm.raw_mark, gm.is_absent')
            ->from('gradebook_mark as gm')->join('gradebook_component as gc', 'gc.id = gm.component_id', 'inner')
            ->where('gc.scheme_id', $schemeID)->get()->result_array();
        $map = array();
        foreach ($rows as $row) $map[$row['component_id']][$row['student_id']] = $row;
        return $map;
    }

    /** Sum the original full marks for a scheduled exam/subject. */
    private function getExamRawMaximum($examID, $classID, $sectionID, $subjectID)
    {
        $row = $this->db->select('mark_distribution')
            ->where(array(
                'exam_id' => $examID,
                'class_id' => $classID,
                'section_id' => $sectionID,
                'subject_id' => $subjectID,
                'session_id' => get_session_id(),
            ))
            ->get('timetable_exam')->row_array();
        if (empty($row)) return 0;
        $distribution = json_decode($row['mark_distribution'], true);
        $maximum = 0;
        if (is_array($distribution)) {
            foreach ($distribution as $item) {
                if (is_array($item) && isset($item['full_mark']) && is_numeric($item['full_mark'])) {
                    $maximum += max(0, (float)$item['full_mark']);
                }
            }
        }
        return $maximum;
    }

    /** Marks of many students for a set of exams: ONE query (not one per student). Key: exam|subject|student */
    private function loadMarkRows($classID, $sectionID, $examIDs, $studentIDs, $subjectIDs)
    {
        $map = array();
        if (empty($examIDs) || empty($studentIDs) || empty($subjectIDs)) {
            return $map;
        }
        $rows = $this->db->select('student_id, exam_id, subject_id, mark, absent')->from('mark')
            ->where(array('session_id' => get_session_id(), 'class_id' => $classID, 'section_id' => $sectionID))
            ->where_in('exam_id', array_values(array_unique($examIDs)))
            ->where_in('subject_id', array_values(array_unique($subjectIDs)))
            ->where_in('student_id', array_values(array_unique($studentIDs)))
            ->get()->result_array();
        foreach ($rows as $r) {
            $k = $r['exam_id'] . '|' . $r['subject_id'] . '|' . $r['student_id'];
            if (!isset($map[$k])) {
                $map[$k] = $r;
            }
        }
        return $map;
    }

    private function rawMaxFromDistribution($json)
    {
        $maximum = 0;
        $distribution = json_decode((string)$json, true);
        if (is_array($distribution)) {
            foreach ($distribution as $item) {
                if (is_array($item) && isset($item['full_mark']) && is_numeric($item['full_mark'])) {
                    $maximum += max(0, (float)$item['full_mark']);
                }
            }
        }
        return $maximum;
    }

    /** Exam marks are entered on their original full-mark scale; convert to the component's gradebook weight. */
    private function calcExamScore($markRow, $rawMaximum, $maxMark)
    {
        $score = 0;
        $absent = false;
        if (!empty($markRow)) {
            $absent = !empty($markRow['absent']);
            if (!$absent && !empty($markRow['mark'])) {
                $values = json_decode($markRow['mark'], true);
                if (is_array($values)) {
                    foreach ($values as $value) {
                        if (is_numeric($value)) {
                            $score += (float)$value;
                        }
                    }
                }
            }
        }
        if ($rawMaximum > 0 && (float)$maxMark > 0) {
            $score = ($score / $rawMaximum) * (float)$maxMark;
        }
        $score = min($score, (float)$maxMark);
        return array('score' => $score, 'absent' => $absent, 'entered' => !empty($markRow));
    }

    public function getExamScores($students, $examComponents, $classID, $sectionID, $subjectID)
    {
        $result = array();
        if (empty($examComponents)) {
            return $result;
        }
        $examIDs = array();
        foreach ($examComponents as $c) {
            $examIDs[] = (int)$c['exam_id'];
        }
        $studentIDs = array();
        foreach ($students as $s) {
            $studentIDs[] = (int)$s['student_id'];
        }
        $marks = $this->loadMarkRows($classID, $sectionID, $examIDs, $studentIDs, array($subjectID));
        $raw = array();
        if (!empty($examIDs)) {
            $rows = $this->db->select('exam_id, mark_distribution')->where(array(
                'class_id' => $classID, 'section_id' => $sectionID, 'subject_id' => $subjectID, 'session_id' => get_session_id(),
            ))->where_in('exam_id', array_values(array_unique($examIDs)))->get('timetable_exam')->result_array();
            foreach ($rows as $r) {
                if (!isset($raw[$r['exam_id']])) {
                    $raw[$r['exam_id']] = $this->rawMaxFromDistribution($r['mark_distribution']);
                }
            }
        }
        foreach ($examComponents as $component) {
            $result[$component['id']] = array();
            $rawMaximum = isset($raw[$component['exam_id']]) ? $raw[$component['exam_id']] : 0;
            foreach ($students as $student) {
                $k = $component['exam_id'] . '|' . $subjectID . '|' . $student['student_id'];
                $result[$component['id']][$student['student_id']] = $this->calcExamScore(isset($marks[$k]) ? $marks[$k] : null, $rawMaximum, $component['max_mark']);
            }
        }
        return $result;
    }

    /**
     * Term scores for EVERY subject of a class/section using a fixed number of queries
     * (previously: several queries per student, per exam, per subject).
     * Returns subject_id => array(scheme, components, scores, total) - same shape as getSubjectTermScores().
     */
    private function bulkSubjectTermScores($branchID, $classID, $sectionID, $subjects, $students, $termID)
    {
        $out = array();
        if (empty($subjects)) {
            return $out;
        }
        $sess = get_session_id();
        $termID = $termID ? (int)$termID : null;
        $by = get_loggedin_user_id();

        // 1) schemes (create the missing ones)
        $this->db->where(array('branch_id' => $branchID, 'session_id' => $sess, 'class_id' => $classID, 'section_id' => $sectionID));
        if ($termID) {
            $this->db->where('term_id', $termID);
        } else {
            $this->db->where('term_id IS NULL', null, false);
        }
        $schemes = array();
        foreach ($this->db->get('gradebook_scheme')->result_array() as $r) {
            if (!isset($schemes[$r['subject_id']])) {
                $schemes[$r['subject_id']] = $r;
            }
        }
        foreach ($subjects as $s) {
            if (!isset($schemes[$s['subject_id']])) {
                $schemes[$s['subject_id']] = $this->getOrCreateScheme($branchID, $classID, $sectionID, $s['subject_id'], $by, $termID);
            }
        }

        // 2) scheduled exams of all subjects at once
        $this->db->select('te.exam_id, te.subject_id, te.mark_distribution, e.name as exam_name, e.gradebook_weight');
        $this->db->from('timetable_exam as te');
        $this->db->join('exam as e', 'e.id = te.exam_id', 'inner');
        $this->db->join('exam_term as et', 'et.id = e.term_id', 'left');
        $this->db->join('gradebook_term as gt', "gt.session_id = e.session_id AND gt.branch_id = 0 AND gt.name = et.name", 'left', false);
        $this->db->where(array('te.branch_id' => $branchID, 'te.session_id' => $sess, 'te.class_id' => $classID, 'te.section_id' => $sectionID));
        if ($termID) {
            $this->db->group_start();
            $this->db->where('e.grading_term_id', $termID);
            $this->db->or_group_start();
            $this->db->where('e.grading_term_id IS NULL', null, false);
            $this->db->where('gt.id', $termID);
            $this->db->group_end();
            $this->db->group_end();
        }
        $this->db->order_by('te.exam_date', 'ASC');
        $tt = array();
        foreach ($this->db->get()->result_array() as $r) {
            $tt[$r['subject_id']][] = $r;
        }

        // 3) existing components of all schemes at once
        $schemeIDs = array();
        foreach ($schemes as $sc) {
            $schemeIDs[] = (int)$sc['id'];
        }
        $existing = array();
        foreach ($this->db->where_in('scheme_id', $schemeIDs)->get('gradebook_component')->result_array() as $c) {
            if ($c['component_type'] === 'exam') {
                $existing[$c['scheme_id']][$c['exam_id']] = $c;
            }
        }

        // 4) sync exam components - write only when something really changed
        $changed = false;
        $inserts = array();
        $rawMax = array();
        foreach ($subjects as $s) {
            $sid = $s['subject_id'];
            $scheme = $schemes[$sid];
            $sort = 1;
            $desired = array();
            if (isset($tt[$sid])) {
                foreach ($tt[$sid] as $row) {
                    $maxMark = $this->rawMaxFromDistributionPlain($row['mark_distribution']);
                    if (!isset($rawMax[$sid][$row['exam_id']])) {
                        $rawMax[$sid][$row['exam_id']] = $this->rawMaxFromDistribution($row['mark_distribution']);
                    }
                    if (isset($row['gradebook_weight']) && $row['gradebook_weight'] !== null && (float)$row['gradebook_weight'] > 0) {
                        $maxMark = (float)$row['gradebook_weight'];
                    }
                    if ($maxMark <= 0) {
                        continue;
                    }
                    $desired[$row['exam_id']] = array('name' => $row['exam_name'], 'max_mark' => $maxMark, 'sort_order' => $sort++);
                }
            }
            foreach ($desired as $examID => $d) {
                $ex = isset($existing[$scheme['id']][$examID]) ? $existing[$scheme['id']][$examID] : null;
                if ($ex) {
                    if ($ex['name'] !== $d['name'] || abs((float)$ex['max_mark'] - $d['max_mark']) > 0.0001 || (int)$ex['sort_order'] !== (int)$d['sort_order']) {
                        $this->db->where('id', $ex['id'])->update('gradebook_component', array(
                            'name' => $d['name'], 'max_mark' => $d['max_mark'], 'sort_order' => $d['sort_order'],
                        ));
                        $changed = true;
                    }
                } else {
                    $inserts[] = array(
                        'scheme_id' => $scheme['id'], 'name' => $d['name'], 'component_type' => 'exam', 'exam_id' => $examID,
                        'max_mark' => $d['max_mark'], 'sort_order' => $d['sort_order'], 'created_by' => $scheme['created_by'],
                    );
                }
            }
        }
        if (!empty($inserts)) {
            $this->db->insert_batch('gradebook_component', $inserts);
            $changed = true;
        }

        // 5) final components of every scheme (one query)
        $comps = array();
        $rows = $this->db->where_in('scheme_id', $schemeIDs)->get('gradebook_component')->result_array();
        usort($rows, function ($a, $b) {
            if ($a['component_type'] !== $b['component_type']) {
                return strcmp($a['component_type'], $b['component_type']);
            }
            if ((int)$a['sort_order'] !== (int)$b['sort_order']) {
                return (int)$a['sort_order'] < (int)$b['sort_order'] ? -1 : 1;
            }
            return (int)$a['id'] < (int)$b['id'] ? -1 : 1;
        });
        $teacherCompIDs = array();
        $examIDs = array();
        foreach ($rows as $c) {
            $comps[$c['scheme_id']][] = $c;
            if ($c['component_type'] === 'exam') {
                $examIDs[] = (int)$c['exam_id'];
            } else {
                $teacherCompIDs[] = (int)$c['id'];
            }
        }

        // 6) teacher marks (one query) and exam marks (one query)
        $teacherMarks = array();
        if (!empty($teacherCompIDs)) {
            foreach ($this->db->select('component_id, student_id, raw_mark')->where_in('component_id', $teacherCompIDs)->get('gradebook_mark')->result_array() as $r) {
                $teacherMarks[$r['component_id']][$r['student_id']] = (float)$r['raw_mark'];
            }
        }
        $studentIDs = array();
        foreach ($students as $st) {
            $studentIDs[] = (int)$st['student_id'];
        }
        $subjectIDs = array();
        foreach ($subjects as $s) {
            $subjectIDs[] = (int)$s['subject_id'];
        }
        $marks = $this->loadMarkRows($classID, $sectionID, $examIDs, $studentIDs, $subjectIDs);

        // 7) totals
        foreach ($subjects as $s) {
            $sid = $s['subject_id'];
            $scheme = $schemes[$sid];
            $list = isset($comps[$scheme['id']]) ? $comps[$scheme['id']] : array();
            $totalMax = 0;
            foreach ($list as $c) {
                $totalMax += (float)$c['max_mark'];
            }
            $scores = array();
            foreach ($students as $st) {
                $stid = $st['student_id'];
                $total = 0;
                foreach ($list as $c) {
                    if ($c['component_type'] === 'exam') {
                        $k = $c['exam_id'] . '|' . $sid . '|' . $stid;
                        $raw = isset($rawMax[$sid][$c['exam_id']]) ? $rawMax[$sid][$c['exam_id']] : 0;
                        $r = $this->calcExamScore(isset($marks[$k]) ? $marks[$k] : null, $raw, $c['max_mark']);
                        $total += (float)$r['score'];
                    } else {
                        $total += isset($teacherMarks[$c['id']][$stid]) ? $teacherMarks[$c['id']][$stid] : 0;
                    }
                }
                $scores[$stid] = min(100, max(0, $total));
            }
            $out[$sid] = array('scheme' => $scheme, 'components' => $list, 'scores' => $scores, 'total' => $totalMax);
        }
        return $out;
    }

    private function rawMaxFromDistributionPlain($json)
    {
        $m = 0;
        $d = json_decode((string)$json, true);
        if (is_array($d)) {
            foreach ($d as $a) {
                if (is_array($a) && isset($a['full_mark']) && is_numeric($a['full_mark'])) {
                    $m += (float)$a['full_mark'];
                }
            }
        }
        return $m;
    }

    public function saveTeacherMarks($schemeID, $marks)
    {
        $components = $this->getComponents($schemeID);
        $allowed = array();
        foreach ($components as $component) if ($component['component_type'] === 'teacher') $allowed[$component['id']] = (float)$component['max_mark'];
        $this->db->trans_start();
        foreach ($marks as $studentID => $studentMarks) {
            foreach ((array)$studentMarks as $componentID => $value) {
                if (!array_key_exists($componentID, $allowed)) continue;
                if ($value === '' || $value === null) {
                    $this->db->where(array('component_id' => $componentID, 'student_id' => $studentID))->delete('gradebook_mark');
                    continue;
                }
                $value = max(0, min((float)$value, $allowed[$componentID]));
                $exists = $this->db->where(array('component_id' => $componentID, 'student_id' => $studentID))->get('gradebook_mark')->row_array();
                $data = array('component_id' => $componentID, 'student_id' => $studentID, 'raw_mark' => $value, 'is_absent' => 0);
                if ($exists) $this->db->where('id', $exists['id'])->update('gradebook_mark', $data);
                else $this->db->insert('gradebook_mark', $data);
            }
        }
        $this->db->trans_complete();
        return $this->db->trans_status();
    }

    public function getSubjectsForClassSection($branchID, $classID, $sectionID)
    {
        $this->db->select('sa.subject_id, s.name as subject_name');
        $this->db->from('subject_assign as sa')->join('subject as s', 's.id = sa.subject_id', 'inner');
        $this->db->where(array('sa.branch_id' => $branchID, 'sa.session_id' => get_session_id(), 'sa.class_id' => $classID, 'sa.section_id' => $sectionID));
        $this->db->group_by(array('sa.subject_id', 's.name'))->order_by('s.name', 'ASC');
        return $this->db->get()->result_array();
    }

    public function getSubjectTermScores($branchID, $classID, $sectionID, $subjectID, $termID, $students = null)
    {
        $students = $students === null ? $this->getStudents($branchID, $classID, $sectionID) : $students;
        $scheme = $this->getOrCreateScheme($branchID, $classID, $sectionID, $subjectID, get_loggedin_user_id(), $termID);
        $components = $this->syncExamComponents($scheme);
        $teacherMarks = $this->getTeacherMarks($scheme['id']);
        $examComponents = array();
        foreach ($components as $component) if ($component['component_type'] === 'exam') $examComponents[] = $component;
        $examScores = $this->getExamScores($students, $examComponents, $classID, $sectionID, $subjectID);
        $scores = array();
        foreach ($students as $student) {
            $total = 0;
            foreach ($components as $component) {
                $sid = $student['student_id'];
                if ($component['component_type'] === 'exam') $total += isset($examScores[$component['id']][$sid]) ? (float)$examScores[$component['id']][$sid]['score'] : 0;
                else $total += isset($teacherMarks[$component['id']][$sid]) ? (float)$teacherMarks[$component['id']][$sid]['raw_mark'] : 0;
            }
            $scores[$sid] = min(100, max(0, $total));
        }
        return array('scheme' => $scheme, 'components' => $components, 'scores' => $scores, 'total' => $this->getComponentTotal($scheme['id']));
    }


    /** Read-only term grade breakdown for a single student. Does not create gradebook schemes. */
    public function getStudentTermGrade($branchID, $studentID, $termID)
    {
        $student = $this->db->select('e.student_id,e.class_id,e.section_id,e.branch_id,c.name as class_name,se.name as section_name,s.first_name,s.last_name,s.register_no')
            ->from('enroll as e')->join('student as s','s.id=e.student_id','inner')
            ->join('class as c','c.id=e.class_id','left')->join('section as se','se.id=e.section_id','left')
            ->where(array('e.student_id'=>$studentID,'e.branch_id'=>$branchID,'e.session_id'=>get_session_id()))->get()->row_array();
        if (empty($student)) return false;
        $term = $this->getTerm($termID); if (empty($term)) return false;
        $subjects = $this->getSubjectsForClassSection($branchID,$student['class_id'],$student['section_id']);
        $rows = array();
        foreach ($subjects as $subject) {
            $scheme = $this->db->where(array('branch_id'=>$branchID,'session_id'=>get_session_id(),'term_id'=>$termID,'class_id'=>$student['class_id'],'section_id'=>$student['section_id'],'subject_id'=>$subject['subject_id']))->get('gradebook_scheme')->row_array();
            if (empty($scheme)) {
                $rows[] = array('subject_id'=>$subject['subject_id'],'subject_name'=>$subject['subject_name'],'score'=>0,'components'=>array(),'has_scheme'=>false);
                continue;
            }
            $this->syncExamComponents($scheme);
            $components = $this->getComponents($scheme['id']);
            $teacherMarks = $this->getTeacherMarks($scheme['id']);
            $breakdown = array(); $total = 0;
            foreach ($components as $component) {
                $score = 0; $max = (float)$component['max_mark'];
                if ($component['component_type'] === 'exam') {
                    $markRow = $this->db->where(array('student_id'=>$studentID,'exam_id'=>$component['exam_id'],'class_id'=>$student['class_id'],'section_id'=>$student['section_id'],'subject_id'=>$subject['subject_id'],'session_id'=>get_session_id()))->get('mark')->row_array();
                    if (!empty($markRow) && empty($markRow['absent']) && !empty($markRow['mark'])) {
                        $values=json_decode($markRow['mark'],true); if(is_array($values)) foreach($values as $v) if(is_numeric($v)) $score += (float)$v;
                    }
                } else {
                    $score = isset($teacherMarks[$component['id']][$studentID]) ? (float)$teacherMarks[$component['id']][$studentID]['raw_mark'] : 0;
                }
                $score=min($score,$max); $total += $score;
                $breakdown[] = array('name'=>$component['name'],'type'=>$component['component_type'],'score'=>$score,'max_mark'=>$max);
            }
            $rows[] = array('subject_id'=>$subject['subject_id'],'subject_name'=>$subject['subject_name'],'score'=>min(100,max(0,$total)),'components'=>$breakdown,'has_scheme'=>true);
        }
        return array('student'=>$student,'term'=>$term,'subjects'=>$rows);
    }

    public function getClassTermReport($branchID, $classID, $sectionID, $termID)
    {
        $students = $this->getStudents($branchID, $classID, $sectionID);
        $subjects = $this->getSubjectsForClassSection($branchID, $classID, $sectionID);
        $subjectScores = $this->bulkSubjectTermScores($branchID, $classID, $sectionID, $subjects, $students, $termID);

        $rows = array();
        foreach ($students as $student) {
            $total = 0; $count = 0; $scores = array();
            foreach ($subjects as $subject) {
                $score = isset($subjectScores[$subject['subject_id']]['scores'][$student['student_id']]) ? $subjectScores[$subject['subject_id']]['scores'][$student['student_id']] : 0;
                $scores[$subject['subject_id']] = $score;
                $total += $score; $count++;
            }
            $average = $count > 0 ? $total / $count : 0;
            $rows[] = array('student' => $student, 'scores' => $scores, 'total' => $total, 'average' => $average, 'subjects_count' => $count);
        }
        usort($rows, function($a, $b) {
            if (abs($a['average'] - $b['average']) < 0.00001) return strcasecmp($a['student']['first_name'].' '.$a['student']['last_name'], $b['student']['first_name'].' '.$b['student']['last_name']);
            return $a['average'] < $b['average'] ? 1 : -1;
        });
        $rank = 0; $position = 0; $lastAverage = null;
        foreach ($rows as &$row) {
            $position++;
            if ($lastAverage === null || abs($lastAverage - $row['average']) > 0.00001) $rank = $position;
            $row['rank'] = $rank; $lastAverage = $row['average'];
        }
        unset($row);
        return array('students' => $rows, 'subjects' => $subjects, 'subject_data' => $subjectScores, 'term' => $this->getTerm($termID));
    }

    public function getAnnualReport($branchID, $classID, $sectionID, $terms)
    {
        $students = $this->getStudents($branchID, $classID, $sectionID);
        $subjects = $this->getSubjectsForClassSection($branchID, $classID, $sectionID);
        $termReports = array();
        foreach ($terms as $term) {
            $termReports[$term['id']] = $this->getClassTermReport($branchID, $classID, $sectionID, $term['id']);
        }

        $lookup = array();
        foreach ($termReports as $tid => $tr) {
            foreach ($tr['students'] as $r) {
                $lookup[$tid][$r['student']['student_id']] = $r;
            }
        }
        $rows = array();
        foreach ($students as $student) {
            $termAverages = array();
            $termScores = array();
            $annualSum = 0;
            $termCount = 0;
            foreach ($terms as $term) {
                $found = isset($lookup[$term['id']][$student['student_id']]) ? $lookup[$term['id']][$student['student_id']] : null;
                $avg = $found ? $found['average'] : 0;
                $termAverages[$term['id']] = $avg;
                $termScores[$term['id']] = $found ? $found['scores'] : array();
                $annualSum += $avg;
                $termCount++;
            }
            $rows[] = array(
                'student' => $student,
                'term_averages' => $termAverages,
                'term_scores' => $termScores,
                'annual_average' => $termCount ? $annualSum / $termCount : 0,
            );
        }
        usort($rows, function($a,$b){
            return abs($a['annual_average'] - $b['annual_average']) < 0.00001
                ? strcasecmp($a['student']['first_name'].' '.$a['student']['last_name'], $b['student']['first_name'].' '.$b['student']['last_name'])
                : ($a['annual_average'] < $b['annual_average'] ? 1 : -1);
        });
        $rank = 0; $pos = 0; $last = null;
        foreach ($rows as &$row) {
            $pos++;
            if ($last === null || abs($last - $row['annual_average']) > 0.00001) $rank = $pos;
            $row['rank'] = $rank;
            $last = $row['annual_average'];
        }
        unset($row);
        return array('students'=>$rows,'subjects'=>$subjects,'term_reports'=>$termReports,'terms'=>$terms);
    }

}
