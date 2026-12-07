<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Marks > Rank List / Report Card / Transfer Sheet / Name List
 * Each page filters a class + section and downloads an Excel file whose
 * layout matches the school's own templates (see libraries/Xlsx_sheets.php).
 */
class Exam_sheets extends Admin_Controller
{
    private $docs = array(
        'rank_list'      => array('title' => 'Rank List',      'icon' => 'fas fa-trophy',         'file' => 'rank_list'),
        'report_card'    => array('title' => 'Report Card',    'icon' => 'fas fa-id-card',        'file' => 'report_card'),
        'transfer_sheet' => array('title' => 'Transfer Sheet', 'icon' => 'fas fa-exchange-alt',   'file' => 'transfer_sheet'),
        'name_list'      => array('title' => 'Name List',      'icon' => 'fas fa-list-ol',        'file' => 'name_list'),
    );

    public function __construct()
    {
        parent::__construct();
        $this->load->model('gradebook_model');
        $this->load->model('subject_model');
        $this->load->library('xlsx_sheets');
        $this->load->library('xlsx_design_fill');
    }

    public function rank_list() { $this->handle('rank_list'); }
    public function report_card() { $this->handle('report_card'); }
    public function transfer_sheet() { $this->handle('transfer_sheet'); }
    public function name_list() { $this->handle('name_list'); }

    private function currentBranch()
    {
        $branch = $this->input->post('branch_id') ?: $this->input->get('branch_id');
        return is_superadmin_loggedin() && $branch ? $branch : $this->application_model->get_branch_id();
    }

    private function fail($doc, $message)
    {
        set_alert('error', $message);
        redirect('exam_sheets/' . $doc);
    }

    private function handle($doc)
    {
        if (!get_permission('exam_mark', 'is_view')) {
            access_denied();
        }
        $branchID = $this->currentBranch();
        if ($_POST) {
            $this->generate($doc, $branchID);
            return;
        }
        $this->data['doc'] = $doc;
        $this->data['active_doc'] = $doc;
        $this->data['doc_info'] = $this->docs[$doc];
        $this->data['branch_id'] = $branchID;
        $this->data['terms'] = $this->gradebook_model->getTerms();
        $this->data['has_design'] = is_file($this->designPath($branchID, $doc));
        $this->data['can_manage_design'] = (loggedin_role_id() != 3);
        $this->data['sub_page'] = 'exam_sheets/form';
        $this->data['main_menu'] = 'mark';
        $this->data['title'] = $this->docs[$doc]['title'];
        $this->load->view('layout/index', $this->data);
    }

    // ------------------------------------------------------------ data helpers
    private function yearLabels()
    {
        $row = $this->db->where('id', get_session_id())->get('schoolyear')->row_array();
        $raw = !empty($row['school_year']) ? trim($row['school_year']) : '';
        $year = str_replace('-', '/', $raw);
        $short = $year;
        if (preg_match('/^(\d{4})\D+(\d{2,4})$/', $raw, $m)) {
            $short = $m[1] . '/' . substr($m[2], -2);
        }
        return array($year, $short);
    }

    private function studentList($branchID, $classID, $sectionID)
    {
        $rows = $this->db->select('e.student_id, s.first_name, s.last_name, s.gender, s.birthday')
            ->from('enroll as e')->join('student as s', 's.id = e.student_id', 'inner')
            ->where(array('e.branch_id' => $branchID, 'e.session_id' => get_session_id(), 'e.class_id' => $classID, 'e.section_id' => $sectionID))
            ->get()->result_array();
        usort($rows, function ($a, $b) {
            return strcasecmp(trim($a['first_name'] . ' ' . $a['last_name']), trim($b['first_name'] . ' ' . $b['last_name']));
        });
        $out = array();
        foreach ($rows as $r) {
            $g = strtolower(trim((string)$r['gender']));
            $gender = ($g === 'male' || $g === 'm') ? 'M' : (($g === 'female' || $g === 'f') ? 'F' : '');
            $age = '';
            $ts = strtotime((string)$r['birthday']);
            if ($ts) {
                $years = (int)floor((time() - $ts) / 31557600);
                if ($years >= 2 && $years <= 80) {
                    $age = $years;
                }
            }
            $out[] = array(
                'id' => $r['student_id'],
                'name' => mb_strtoupper(trim($r['first_name'] . ' ' . $r['last_name']), 'UTF-8'),
                'gender' => $gender,
                'age' => $age,
            );
        }
        return $out;
    }

    /**
     * Collect every student's score per subject per term using the existing Gradebook.
     * A term with no marks entered at all is treated as "no data" (left blank, not 0).
     */
    private function resultMatrix($branchID, $classID, $sectionID, $students)
    {
        $terms = $this->gradebook_model->getTerms();
        if (empty($terms)) {
            return false;
        }
        $report = $this->gradebook_model->getAnnualReport($branchID, $classID, $sectionID, $terms);
        $subjects = array();
        foreach ($report['subjects'] as $s) {
            $subjects[] = array('id' => $s['subject_id'], 'name' => $s['subject_name']);
        }
        $raw = array();
        foreach ($report['students'] as $row) {
            $raw[$row['student']['student_id']] = $row['term_scores'];
        }
        $hasData = array();
        foreach ($terms as $ti => $t) {
            $hasData[$ti] = false;
            foreach ($raw as $sid => $ts) {
                if (!empty($ts[$t['id']])) {
                    foreach ($ts[$t['id']] as $v) {
                        if ((float)$v > 0) {
                            $hasData[$ti] = true;
                        }
                    }
                }
            }
        }
        $m = array();
        foreach ($students as $st) {
            $sid = $st['id'];
            foreach ($terms as $ti => $t) {
                foreach ($subjects as $sub) {
                    $v = null;
                    if ($hasData[$ti]) {
                        $v = isset($raw[$sid][$t['id']][$sub['id']]) ? (float)$raw[$sid][$t['id']][$sub['id']] : 0.0;
                    }
                    $m[$sid][$ti][$sub['id']] = $v;
                }
            }
        }
        return array('terms' => $terms, 'subjects' => $subjects, 'm' => $m, 'has' => $hasData);
    }

    private function meanOf($vals)
    {
        $p = array();
        foreach ($vals as $v) {
            if ($v !== null) {
                $p[] = (float)$v;
            }
        }
        return count($p) ? array_sum($p) / count($p) : null;
    }

    // ------------------------------------------------------------ generation
    private function generate($doc, $branchID)
    {
        $classID = $this->input->post('class_id');
        $sectionID = $this->input->post('section_id');
        if (empty($branchID) || empty($classID) || empty($sectionID)) {
            $this->fail($doc, 'Please select the class and section.');
        }
        if (loggedin_role_id() == 3) {
            $branch = $this->db->where('id', $branchID)->get('branch')->row_array();
            if (!empty($branch['teacher_restricted']) && !$this->subject_model->getClassTeacherByClassSection($classID, $sectionID)) {
                $this->fail($doc, 'Only the class teacher of this class and section can download this file.');
            }
        }
        $students = $this->studentList($branchID, $classID, $sectionID);
        if (empty($students)) {
            $this->fail($doc, 'There are no students enrolled in the selected class and section.');
        }
        list($year, $short) = $this->yearLabels();
        $data = array(
            'year' => $year,
            'year_short' => $short,
            'class_name' => get_type_name_by_id('class', $classID),
            'section_name' => get_type_name_by_id('section', $sectionID),
            'students' => $students,
        );

        if ($doc !== 'name_list') {
            $res = $this->resultMatrix($branchID, $classID, $sectionID, $students);
            if ($res === false) {
                $this->fail($doc, 'No academic terms are defined. Please add them in Marks > Academic Terms / Semesters first.');
            }
            if (empty($res['subjects'])) {
                $this->fail($doc, 'No subjects are assigned to the selected class and section.');
            }
            $terms = $res['terms'];
            $subjects = $res['subjects'];
            $m = $res['m'];
            $has = $res['has'];

            if ($doc === 'rank_list') {
                $data = $this->buildRankList($doc, $data, $students, $subjects, $terms, $m, $has);
            } elseif ($doc === 'transfer_sheet') {
                $scores = array();
                foreach ($students as $st) {
                    foreach ($subjects as $sub) {
                        $list = array();
                        for ($ti = 0; $ti < 4; $ti++) {
                            $list[] = isset($m[$st['id']][$ti][$sub['id']]) ? $m[$st['id']][$ti][$sub['id']] : null;
                        }
                        $scores[$st['id']][$sub['id']] = $list;
                    }
                }
                $data['subjects'] = $subjects;
                $data['terms'] = $terms;
                $data['scores'] = $scores;
            } else {
                if (count($subjects) > 11) {
                    $this->fail($doc, 'The report card layout holds up to 11 subjects, but this class has ' . count($subjects) . '.');
                }
                $data = $this->buildReportCard($data, $students, $subjects, $terms, $m, $has);
            }
        }

        $mode = $this->input->post('mode');
        if ($mode === 'edit') {
            $this->openEditor($doc, $data, $branchID);
            return;
        }
        $this->deliver($doc, $data, $branchID, $mode === 'design', $doc);
    }

    // ------------------------------------------------------------ delivery (default design or uploaded design)
    private function designDir()
    {
        return FCPATH . 'uploads/sheet_designs/';
    }

    /** One saved design per document type for the whole school (older per-branch files are still found). */
    private function designPath($branchID, $doc)
    {
        $global = $this->designDir() . $doc . '.xlsx';
        if (is_file($global)) {
            return $global;
        }
        $legacy = glob($this->designDir() . '*_' . $doc . '.xlsx');
        if (!empty($legacy)) {
            return $legacy[0];
        }
        return $global;
    }

    private function binary($doc, $data)
    {
        if ($doc === 'name_list') {
            return $this->xlsx_sheets->nameList($data);
        }
        if ($doc === 'rank_list') {
            return $this->xlsx_sheets->rankList($data);
        }
        if ($doc === 'transfer_sheet') {
            return $this->xlsx_sheets->transferSheet($data);
        }
        return $this->xlsx_sheets->reportCard($data);
    }

    private function deliver($doc, $data, $branchID, $useDesign, $failDoc)
    {
        try {
            if ($useDesign) {
                $path = $this->designPath($branchID, $doc);
                if (!is_file($path)) {
                    $this->fail($failDoc, 'No custom design has been uploaded for this document yet.');
                }
                $bin = $this->fillDesign($doc, $data, $path);
            } else {
                $bin = $this->binary($doc, $data);
            }
        } catch (Exception $ex) {
            $this->fail($failDoc, $ex->getMessage());
        }
        $name = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $this->docs[$doc]['title'] . '_' . $data['class_name'] . '_' . $data['section_name']);
        $this->load->helper('download');
        force_download($name . '.xlsx', $bin);
    }

    /** Turn the document data into placeholder values and fill the uploaded design. */
    private function fillDesign($doc, $d, $path)
    {
        $base = array('class' => $d['class_name'], 'section' => $d['section_name'], 'year' => $d['year']);
        $round = function ($v) {
            return ($v === null) ? null : round((float)$v, 2);
        };
        if ($doc === 'name_list') {
            $items = array();
            foreach ($d['students'] as $i => $s) {
                $items[] = array('no' => $i + 1, 'name' => $s['name'], 'gender' => $s['gender'], 'age' => ($s['age'] === '' ? null : (int)$s['age']));
            }
            $glob = array_merge($base, array('count' => count($items)));
            return $this->xlsx_design_fill->fill($path, array($glob), array($items), array('no', 'name', 'gender', 'age'));
        }
        if ($doc === 'rank_list') {
            $ranks = array();
            foreach ($d['tables'] as $t => $tab) {
                $ranks[$t] = $this->xlsx_sheets->rankValues($tab['avg']);
            }
            $items = array();
            foreach ($d['students'] as $i => $s) {
                $it = array('no' => $i + 1, 'name' => $s['name'],
                    'average' => $round($d['tables'][0]['avg'][$i]), 'rank' => $ranks[0][$i],
                    'average2' => null, 'rank2' => null);
                if (isset($d['tables'][1])) {
                    $it['average2'] = $round($d['tables'][1]['avg'][$i]);
                    $it['rank2'] = $ranks[1][$i];
                }
                $items[] = $it;
            }
            $glob = array_merge($base, array('term' => $d['tables'][0]['title'], 'term2' => isset($d['tables'][1]) ? $d['tables'][1]['title'] : ''));
            return $this->xlsx_design_fill->fill($path, array($glob), array($items), array('no', 'name', 'average', 'rank', 'average2', 'rank2'));
        }
        if ($doc === 'transfer_sheet') {
            $globs = array();
            $lists = array();
            $names = array();
            $defaults = array('1st Term', '2nd Term', '3rd Term', '4th Term');
            foreach ($d['subjects'] as $sub) {
                $g = array_merge($base, array('subject' => $sub['name']));
                for ($j = 0; $j < 4; $j++) {
                    $g['term' . ($j + 1) . '_name'] = isset($d['terms'][$j]) ? $d['terms'][$j]['name'] : $defaults[$j];
                }
                $items = array();
                foreach ($d['students'] as $i => $s) {
                    $vals = $d['scores'][$s['id']][$sub['id']];
                    $present = array();
                    $it = array('no' => $i + 1, 'name' => $s['name']);
                    for ($j = 0; $j < 4; $j++) {
                        $v = isset($vals[$j]) ? $vals[$j] : null;
                        $it['term' . ($j + 1)] = $round($v);
                        if ($v !== null) {
                            $present[] = round((float)$v, 2);
                        }
                    }
                    $it['yearly'] = count($present) ? round(array_sum($present) / count($present), 2) : null;
                    $items[] = $it;
                }
                $globs[] = $g;
                $lists[] = $items;
                $names[] = $sub['name'];
            }
            return $this->xlsx_design_fill->fill($path, $globs, $lists, array('no', 'name', 'term1', 'term2', 'term3', 'term4', 'yearly'), $names);
        }
        // report card: one sheet per student
        $keys = array('q1', 'q2', 'sem1', 'q3', 'q4', 'yearly');
        $globs = array();
        $lists = array();
        $names = array();
        foreach ($d['students'] as $s) {
            $card = $d['card'][$s['id']];
            $g = array_merge($base, array('name' => $s['name'], 'age' => ($s['age'] === '' ? null : (int)$s['age']), 'gender' => $s['gender']));
            foreach ($keys as $ci => $k) {
                $g['h_' . $k] = isset($d['col_headers'][$ci]) && $d['col_headers'][$ci] !== '' ? $d['col_headers'][$ci] : array('1st quarter', '2nd quarter', '1st semester', '3rd quarter', '4th quarter', 'Yearly average')[$ci];
                $present = array();
                foreach ($card['cols'][$ci] as $v) {
                    if ($v !== null) {
                        $present[] = round((float)$v, 2);
                    }
                }
                $g['total_' . $k] = count($present) ? round(array_sum($present), 2) : null;
                $g['average_' . $k] = count($present) ? round(array_sum($present) / count($present), 2) : null;
                $g['rank_' . $k] = $card['rank'][$ci];
            }
            $items = array();
            foreach ($d['subjects'] as $sub) {
                $it = array('subject' => $sub['name']);
                foreach ($keys as $ci => $k) {
                    $it[$k] = isset($card['cols'][$ci][$sub['id']]) ? $round($card['cols'][$ci][$sub['id']]) : null;
                }
                $items[] = $it;
            }
            $globs[] = $g;
            $lists[] = $items;
            $names[] = $s['name'];
        }
        return $this->xlsx_design_fill->fill($path, $globs, $lists, array('subject', 'q1', 'q2', 'sem1', 'q3', 'q4', 'yearly'), $names);
    }

    // ------------------------------------------------------------ editor (preview, change, then download)
    private function openEditor($doc, $d, $branchID)
    {
        $em = array('doc' => $doc, 'year' => $d['year'], 'year_short' => $d['year_short'], 'class_name' => $d['class_name'],
            'section_name' => $d['section_name'], 'students' => array());
        foreach ($d['students'] as $s) {
            $em['students'][] = array('name' => $s['name'], 'gender' => $s['gender'], 'age' => $s['age']);
        }
        if ($doc === 'rank_list') {
            $em['tables'] = array();
            foreach ($d['tables'] as $t) {
                $avg = array();
                foreach ($t['avg'] as $v) {
                    $avg[] = ($v === null) ? null : round((float)$v, 2);
                }
                $em['tables'][] = array('title' => $t['title'], 'avg' => $avg);
            }
        }
        if ($doc === 'transfer_sheet') {
            $em['subjects'] = array();
            foreach ($d['subjects'] as $sub) {
                $em['subjects'][] = $sub['name'];
            }
            $em['terms'] = array();
            $defaults = array('1st Term', '2nd Term', '3rd Term', '4th Term');
            for ($j = 0; $j < 4; $j++) {
                $em['terms'][] = isset($d['terms'][$j]) ? $d['terms'][$j]['name'] : $defaults[$j];
            }
            $em['scores'] = array();
            foreach ($d['students'] as $s) {
                $row = array();
                foreach ($d['subjects'] as $sub) {
                    $vals = array();
                    for ($j = 0; $j < 4; $j++) {
                        $v = isset($d['scores'][$s['id']][$sub['id']][$j]) ? $d['scores'][$s['id']][$sub['id']][$j] : null;
                        $vals[] = ($v === null) ? null : round((float)$v, 2);
                    }
                    $row[] = $vals;
                }
                $em['scores'][] = $row;
            }
        }
        if ($doc === 'report_card') {
            $em['subjects'] = array();
            foreach ($d['subjects'] as $sub) {
                $em['subjects'][] = $sub['name'];
            }
            $em['col_headers'] = $d['col_headers'];
            $defaults = array('1st quarter', '2nd quarter', '1st semester', '3rd quarter', '4th quarter', 'Yearly average');
            foreach ($em['col_headers'] as $k => $h) {
                if ($h === '') {
                    $em['col_headers'][$k] = $defaults[$k];
                }
            }
            $em['card'] = array();
            foreach ($d['students'] as $s) {
                $c = $d['card'][$s['id']];
                $cols = array();
                for ($ci = 0; $ci < 6; $ci++) {
                    $col = array();
                    foreach ($d['subjects'] as $sub) {
                        $v = isset($c['cols'][$ci][$sub['id']]) ? $c['cols'][$ci][$sub['id']] : null;
                        $col[] = ($v === null) ? null : round((float)$v, 2);
                    }
                    $cols[] = $col;
                }
                $em['card'][] = array('cols' => $cols, 'rank' => $c['rank']);
            }
        }
        $this->data['doc'] = $doc;
        $this->data['active_doc'] = $doc;
        $this->data['doc_info'] = $this->docs[$doc];
        $this->data['model_json'] = json_encode($em, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
        $this->data['has_design'] = is_file($this->designPath($branchID, $doc));
        $this->data['sub_page'] = 'exam_sheets/editor';
        $this->data['main_menu'] = 'mark';
        $this->data['title'] = $this->docs[$doc]['title'];
        $this->load->view('layout/index', $this->data);
    }

    private function str($v, $max = 200)
    {
        return mb_substr(trim((string)$v), 0, $max, 'UTF-8');
    }

    private function numOrNull($v)
    {
        if ($v === null || $v === '' || !is_numeric($v)) {
            return null;
        }
        return (float)$v;
    }

    /** Rebuild builder data from the (user edited) editor model. */
    private function fromEditor($doc, $em)
    {
        if (!is_array($em) || empty($em['students']) || !is_array($em['students']) || count($em['students']) > 400) {
            return false;
        }
        $d = array(
            'year' => $this->str(isset($em['year']) ? $em['year'] : ''),
            'year_short' => $this->str(isset($em['year_short']) ? $em['year_short'] : ''),
            'class_name' => $this->str(isset($em['class_name']) ? $em['class_name'] : ''),
            'section_name' => $this->str(isset($em['section_name']) ? $em['section_name'] : ''),
            'students' => array(),
        );
        foreach (array_values($em['students']) as $i => $s) {
            $age = isset($s['age']) ? $this->str($s['age'], 3) : '';
            $d['students'][] = array('id' => $i, 'name' => $this->str(isset($s['name']) ? $s['name'] : ''),
                'gender' => $this->str(isset($s['gender']) ? $s['gender'] : '', 1), 'age' => is_numeric($age) ? (int)$age : '');
        }
        $n = count($d['students']);
        if ($doc === 'rank_list') {
            $d['tables'] = array();
            foreach (array_slice(array_values(isset($em['tables']) && is_array($em['tables']) ? $em['tables'] : array()), 0, 2) as $t) {
                $avg = array();
                for ($i = 0; $i < $n; $i++) {
                    $avg[] = $this->numOrNull(isset($t['avg'][$i]) ? $t['avg'][$i] : null);
                }
                $d['tables'][] = array('title' => $this->str(isset($t['title']) ? $t['title'] : ''), 'avg' => $avg);
            }
            if (empty($d['tables'])) {
                return false;
            }
        }
        if ($doc === 'transfer_sheet' || $doc === 'report_card') {
            $subs = array_values(isset($em['subjects']) && is_array($em['subjects']) ? $em['subjects'] : array());
            if (empty($subs) || count($subs) > ($doc === 'report_card' ? 11 : 40)) {
                return false;
            }
            $d['subjects'] = array();
            foreach ($subs as $i => $name) {
                $d['subjects'][] = array('id' => $i, 'name' => $this->str($name));
            }
        }
        if ($doc === 'transfer_sheet') {
            $d['terms'] = array();
            $terms = array_values(isset($em['terms']) && is_array($em['terms']) ? $em['terms'] : array());
            for ($j = 0; $j < 4; $j++) {
                $d['terms'][] = array('id' => $j, 'name' => $this->str(isset($terms[$j]) ? $terms[$j] : ''));
            }
            $d['scores'] = array();
            for ($i = 0; $i < $n; $i++) {
                foreach ($d['subjects'] as $k => $sub) {
                    $vals = array();
                    for ($j = 0; $j < 4; $j++) {
                        $vals[] = $this->numOrNull(isset($em['scores'][$i][$k][$j]) ? $em['scores'][$i][$k][$j] : null);
                    }
                    $d['scores'][$i][$k] = $vals;
                }
            }
        }
        if ($doc === 'report_card') {
            $d['col_headers'] = array();
            $hd = array_values(isset($em['col_headers']) && is_array($em['col_headers']) ? $em['col_headers'] : array());
            for ($c = 0; $c < 6; $c++) {
                $d['col_headers'][] = $this->str(isset($hd[$c]) ? $hd[$c] : '');
            }
            $d['card'] = array();
            for ($i = 0; $i < $n; $i++) {
                $cols = array();
                $rank = array();
                for ($c = 0; $c < 6; $c++) {
                    $col = array();
                    foreach ($d['subjects'] as $k => $sub) {
                        $col[$k] = $this->numOrNull(isset($em['card'][$i]['cols'][$c][$k]) ? $em['card'][$i]['cols'][$c][$k] : null);
                    }
                    $cols[] = $col;
                    $r = isset($em['card'][$i]['rank'][$c]) ? $em['card'][$i]['rank'][$c] : null;
                    $rank[] = (is_numeric($r) ? (int)$r : null);
                }
                $d['card'][$i] = array('cols' => $cols, 'rank' => $rank);
            }
        }
        return $d;
    }

    /** POST: the edited document -> Excel download. */
    public function export()
    {
        if (!get_permission('exam_mark', 'is_view') || !$_POST) {
            access_denied();
        }
        $doc = $this->input->post('doc');
        if (!isset($this->docs[$doc])) {
            access_denied();
        }
        $em = json_decode((string)$this->input->post('payload'), true);
        $d = $this->fromEditor($doc, $em);
        if ($d === false) {
            $this->fail($doc, 'The edited document was not valid. Please generate it again.');
        }
        $this->deliver($doc, $d, $this->currentBranch(), $this->input->post('use_design') === '1', $doc);
    }

    // ------------------------------------------------------------ custom design upload
    public function upload_design()
    {
        if (!get_permission('exam_mark', 'is_view') || !$_POST || loggedin_role_id() == 3) {
            access_denied();
        }
        $doc = $this->input->post('doc');
        if (!isset($this->docs[$doc])) {
            access_denied();
        }
        if (!class_exists('ZipArchive')) {
            $this->fail($doc, 'The PHP zip extension is required to use custom designs.');
        }
        if (empty($_FILES['design']['name']) || $_FILES['design']['error'] !== UPLOAD_ERR_OK) {
            $this->fail($doc, 'Please choose an .xlsx file to upload.');
        }
        $ext = strtolower(pathinfo($_FILES['design']['name'], PATHINFO_EXTENSION));
        if ($ext !== 'xlsx' || $_FILES['design']['size'] > 5 * 1024 * 1024) {
            $this->fail($doc, 'The design must be an .xlsx file smaller than 5 MB.');
        }
        $z = new ZipArchive();
        if ($z->open($_FILES['design']['tmp_name']) !== true || $z->locateName('xl/workbook.xml') === false) {
            $this->fail($doc, 'That file is not a valid Excel (.xlsx) workbook.');
        }
        $z->close();
        $dir = $this->designDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        foreach ((array)glob($dir . '*_' . $doc . '.xlsx') as $old) {
            @unlink($old);
        }
        if (!move_uploaded_file($_FILES['design']['tmp_name'], $dir . $doc . '.xlsx')) {
            $this->fail($doc, 'The design could not be saved (check that uploads/ is writable).');
        }
        set_alert('success', 'Custom design saved. Use "Download with my design" to generate files from it.');
        redirect('exam_sheets/' . $doc);
    }

    public function remove_design()
    {
        if (!get_permission('exam_mark', 'is_view') || !$_POST || loggedin_role_id() == 3) {
            access_denied();
        }
        $doc = $this->input->post('doc');
        if (!isset($this->docs[$doc])) {
            access_denied();
        }
        @unlink($this->designDir() . $doc . '.xlsx');
        foreach ((array)glob($this->designDir() . '*_' . $doc . '.xlsx') as $old) {
            @unlink($old);
        }
        set_alert('success', 'Custom design removed. The default design will be used.');
        redirect('exam_sheets/' . $doc);
    }

    private function buildRankList($doc, $data, $students, $subjects, $terms, $m, $has)
    {
        $a = $this->input->post('term_a');
        $b = $this->input->post('term_b');
        $tables = array();
        foreach (array($a, $b) as $pick) {
            if ($pick === null || $pick === '') {
                continue;
            }
            $avg = array();
            $title = '';
            if ($pick === 'yearly') {
                $title = 'YEARLY AVERAGE';
                foreach ($students as $st) {
                    $termAvgs = array();
                    foreach ($terms as $ti => $t) {
                        $termAvgs[] = $has[$ti] ? $this->meanOf($m[$st['id']][$ti]) : null;
                    }
                    $avg[] = $this->meanOf($termAvgs);
                }
            } else {
                $found = null;
                foreach ($terms as $ti => $t) {
                    if ((string)$t['id'] === (string)$pick) {
                        $found = $ti;
                        $title = $t['name'];
                    }
                }
                if ($found === null) {
                    $this->fail($doc, 'Invalid term selected.');
                }
                foreach ($students as $st) {
                    $avg[] = $has[$found] ? $this->meanOf($m[$st['id']][$found]) : null;
                }
            }
            $tables[] = array('title' => $title, 'avg' => $avg);
        }
        if (empty($tables)) {
            $this->fail($doc, 'Please select a term.');
        }
        $any = false;
        foreach ($tables as $t) {
            foreach ($t['avg'] as $v) {
                if ($v !== null) {
                    $any = true;
                }
            }
        }
        if (!$any) {
            $this->fail($doc, 'No marks have been entered for the selected term yet.');
        }
        $data['tables'] = $tables;
        return $data;
    }

    
private function buildReportCard($data, $students, $subjects, $terms, $m, $has)
{
    $card = array();

    $avgByCol = array(
        0 => array(),
        1 => array(),
        2 => array(),
        3 => array(),
        4 => array(),
        5 => array()
    );

    foreach ($students as $st) {
        $sid = $st['id'];

        $cols = array(
            array(), array(), array(),
            array(), array(), array()
        );

        foreach ($subjects as $sub) {
            $x = $sub['id'];
            $t = array();

            for ($ti = 0; $ti < 4; $ti++) {
                $t[$ti] = isset($m[$sid][$ti][$x])
                    ? $m[$sid][$ti][$x]
                    : null;
            }

            // Individual quarter marks
            $cols[0][$x] = $t[0];
            $cols[1][$x] = $t[1];

            // First semester average (requires both quarters)
            $cols[2][$x] = (
                $t[0] !== null && $t[1] !== null
            ) ? ($t[0] + $t[1]) / 2 : null;

            // Third and fourth quarters
            $cols[3][$x] = $t[2];
            $cols[4][$x] = $t[3];

            // Yearly average: requires all four quarters
            $allTermsFilled = true;

            for ($i = 0; $i < 4; $i++) {
                if ($t[$i] === null) {
                    $allTermsFilled = false;
                    break;
                }
            }

            $cols[5][$x] = $allTermsFilled
                ? array_sum($t) / 4
                : null;
        }

        // Calculate student averages for each column
        for ($c = 0; $c < 6; $c++) {
            $avgByCol[$c][] = $this->meanOf($cols[$c]);
        }

        $card[$sid] = array(
            'cols' => $cols,
            'rank' => array(null, null, null, null, null, null)
        );
    }

    // Calculate rankings
    for ($c = 0; $c < 6; $c++) {
        $ranks = $this->xlsx_sheets->rankValues($avgByCol[$c]);

        foreach ($students as $i => $st) {
            $card[$st['id']]['rank'][$c] = $ranks[$i];
        }
    }

    $data['subjects'] = $subjects;
    $data['card'] = $card;

    $data['col_headers'] = array(
        isset($terms[0]) ? $terms[0]['name'] : '',
        isset($terms[1]) ? $terms[1]['name'] : '',
        '',
        isset($terms[2]) ? $terms[2]['name'] : '',
        isset($terms[3]) ? $terms[3]['name'] : '',
        ''
    );

    return $data;
}

}
