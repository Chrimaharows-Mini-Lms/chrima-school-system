<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Builds the Rank List, Name List, Transfer Sheet and Report Card Excel files.
 * The layout, fonts, borders, colours, logos and WordArt titles come from the
 * school's own Excel templates stored in application/third_party/xlsx_templates/.
 * No external library is required (uses CodeIgniter's Zip library + zlib).
 */
class Xlsx_sheets
{
    private $CI;
    private $dir;

    public function __construct()
    {
        $this->CI =& get_instance();
        $this->dir = APPPATH . 'third_party/xlsx_templates/';
    }

    // ------------------------------------------------------------ helpers
    private function esc($s)
    {
        return htmlspecialchars((string)$s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function num($v)
    {
        if (is_int($v)) {
            return (string)$v;
        }
        $r = round((float)$v, 4);
        $s = rtrim(rtrim(number_format($r, 4, '.', ''), '0'), '.');
        return ($s === '' || $s === '-0') ? '0' : $s;
    }

    private function cStr($ref, $s, $text)
    {
        return '<c r="' . $ref . '" s="' . $s . '" t="inlineStr"><is><t xml:space="preserve">' . $this->esc($text) . '</t></is></c>';
    }

    private function cNum($ref, $s, $v)
    {
        return '<c r="' . $ref . '" s="' . $s . '"><v>' . $this->num($v) . '</v></c>';
    }

    private function cBlank($ref, $s)
    {
        return '<c r="' . $ref . '" s="' . $s . '"/>';
    }

    private function cForm($ref, $s, $f, $cached)
    {
        if ($cached === null || $cached === '') {
            return '<c r="' . $ref . '" s="' . $s . '" t="str"><f>' . $this->esc($f) . '</f><v></v></c>';
        }
        return '<c r="' . $ref . '" s="' . $s . '"><f>' . $this->esc($f) . '</f><v>' . $this->num($cached) . '</v></c>';
    }

    private function rowXml($n, $cells, $ht = null)
    {
        $attr = $ht ? ' ht="' . $this->num($ht) . '" customHeight="1"' : '';
        return '<row r="' . $n . '"' . $attr . '>' . implode('', $cells) . '</row>';
    }

    private function sheetXml($spec, $rows, $merges, $pageSetup, $breaks = array())
    {
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
        $x .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
        if (!empty($spec['fit_to_page'])) {
            $x .= '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>';
        }
        $x .= '<sheetViews><sheetView tabSelected="1" workbookViewId="0"/></sheetViews><sheetFormatPr defaultRowHeight="15"/>';
        $x .= $spec['cols'] . '<sheetData>' . implode('', $rows) . '</sheetData>';
        if (!empty($merges)) {
            $x .= '<mergeCells count="' . count($merges) . '">';
            foreach ($merges as $m) {
                $x .= '<mergeCell ref="' . $m . '"/>';
            }
            $x .= '</mergeCells>';
        }
        $x .= $spec['margins'] . $pageSetup;
        if (!empty($breaks)) {
            $x .= '<rowBreaks count="' . count($breaks) . '" manualBreakCount="' . count($breaks) . '">';
            foreach ($breaks as $b) {
                $x .= '<brk id="' . $b . '" max="16383" man="1"/>';
            }
            $x .= '</rowBreaks>';
        }
        $x .= '<drawing r:id="rId1"/></worksheet>';
        return $x;
    }

    private function shiftAnchor($a, $dy, &$idc)
    {
        $a = preg_replace_callback('/<xdr:row>(\d+)<\/xdr:row>/', function ($m) use ($dy) {
            return '<xdr:row>' . ((int)$m[1] + $dy) . '</xdr:row>';
        }, $a);
        $a = preg_replace_callback('/cNvPr id="\d+"/', function ($m) use (&$idc) {
            $idc++;
            return 'cNvPr id="' . $idc . '"';
        }, $a);
        return $a;
    }

    private function drawingXml($spec, $anchors)
    {
        return $spec['draw_head'] . implode('', $anchors) . '</xdr:wsDr>';
    }

    private function loadSpec($doc)
    {
        $json = file_get_contents($this->dir . $doc . '/spec.json');
        return json_decode($json, true);
    }

    /** Excel-style RANK (descending, ties share a rank). Null stays null. */
    public function rankValues($vals)
    {
        $out = array();
        foreach ($vals as $v) {
            if ($v === null) {
                $out[] = null;
                continue;
            }
            $higher = 0;
            foreach ($vals as $w) {
                if ($w !== null && round($w, 2) > round($v, 2)) {
                    $higher++;
                }
            }
            $out[] = 1 + $higher;
        }
        return $out;
    }

    private function colIndexName($i)
    {
        return chr(ord('A') + $i);
    }

    /** Pack the template package + generated sheet/drawing into an xlsx binary string. */
    private function pack($doc, $sheet, $drawing)
    {
        $base = $this->dir . $doc . '/parts';
        $this->CI->load->library('zip');
        $this->CI->zip->clear_data();
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $full = str_replace('\\', '/', $file->getPathname());
            $rel = ltrim(substr($full, strlen(str_replace('\\', '/', $base))), '/');
            $this->CI->zip->add_data($rel, file_get_contents($file->getPathname()));
        }
        $this->CI->zip->add_data('xl/worksheets/sheet1.xml', $sheet);
        $this->CI->zip->add_data('xl/drawings/drawing1.xml', $drawing);
        return $this->CI->zip->get_zip();
    }

    // ------------------------------------------------------------ NAME LIST
    public function nameList($d)
    {
        $sp = $this->loadSpec('name_list');
        $rows = array();
        $rows[] = $this->rowXml(6, array($this->cStr('A6', 1, 'Student Name list'), $this->cStr('C6', 0, 'AC. YEAR'), $this->cStr('D6', 0, $d['year'])), 16.5);
        $rows[] = $this->rowXml(7, array($this->cStr('A7', 1, 'Grade & Section'), $this->cStr('C7', 2, $d['class_name']), $this->cStr('D7', 2, $d['section_name'])), 17.25);
        $rows[] = $this->rowXml(8, array($this->cStr('A8', 13, 'No'), $this->cStr('B8', 3, 'Students’ Name'), $this->cStr('C8', 3, 'Gender'), $this->cStr('D8', 3, 'Age')), 15.75);
        $i = 0;
        foreach ($d['students'] as $s) {
            $i++;
            $r = 8 + $i;
            $st = ($i % 2 == 1) ? array(7, 5, 10, 9) : array(4, 8, 6, 9);
            $age = ($s['age'] !== null && $s['age'] !== '') ? $this->cNum('D' . $r, $st[3], $s['age']) : $this->cBlank('D' . $r, $st[3]);
            $rows[] = $this->rowXml($r, array(
                $this->cNum('A' . $r, $st[0], $i),
                $this->cStr('B' . $r, $st[1], $s['name']),
                $this->cStr('C' . $r, $st[2], $s['gender']),
                $age
            ), 15.75);
        }
        $ps = '<pageSetup paperSize="9" fitToHeight="0" orientation="portrait"/>';
        $sheet = $this->sheetXml($sp, $rows, array(), $ps);
        $idc = 0;
        $an = array(
            $this->shiftAnchor(str_replace('{{TITLE}}', $this->esc($d['year_short'] . ' Academic Year Name List'), $sp['anchors'][0]), 0, $idc),
            $this->shiftAnchor($sp['anchors'][1], 0, $idc)
        );
        return $this->pack('name_list', $sheet, $this->drawingXml($sp, $an));
    }

    // ------------------------------------------------------------ RANK LIST
    public function rankList($d)
    {
        $sp = $this->loadSpec('rank_list');
        $tabs = $d['tables'];
        $two = count($tabs) == 2;
        $gs = $d['class_name'] . ' ' . $d['section_name'];
        $c6 = array($this->cStr('A6', 1, 'Student Name list'), $this->cStr('C6', 0, 'AC. YEAR'), $this->cStr('D6', 0, $d['year']));
        $c7 = array($this->cStr('A7', 1, 'Grade & Section'), $this->cStr('C7', 2, $gs), $this->cStr('D7', 10, $tabs[0]['title']));
        $c8 = array($this->cStr('A8', 13, 'No'), $this->cStr('B8', 3, 'Students’ Name'), $this->cStr('C8', 3, 'AVERAGE'), $this->cStr('D8', 3, 'RANK'));
        if ($two) {
            $c6[] = $this->cStr('G6', 1, 'Student Name list');
            $c6[] = $this->cStr('I6', 0, 'AC. YEAR');
            $c6[] = $this->cStr('J6', 0, $d['year']);
            $c7[] = $this->cStr('G7', 1, 'Grade & Section');
            $c7[] = $this->cStr('I7', 2, $gs);
            $c7[] = $this->cStr('J7', 36, $tabs[1]['title']);
            $c8[] = $this->cStr('G8', 13, 'No');
            $c8[] = $this->cStr('H8', 3, 'Students’ Name');
            $c8[] = $this->cStr('I8', 3, 'AVERAGE');
            $c8[] = $this->cStr('J8', 3, 'RANK');
        }
        $rows = array($this->rowXml(6, $c6, 16.5), $this->rowXml(7, $c7, 17.25), $this->rowXml(8, $c8, 29.25));
        $n = count($d['students']);
        $last = 8 + $n;
        $ranks = array();
        foreach ($tabs as $t) {
            $ranks[] = $this->rankValues($t['avg']);
        }
        $colSets = array(array('A', 'B', 'C', 'D'), array('G', 'H', 'I', 'J'));
        for ($i = 1; $i <= $n; $i++) {
            $r = 8 + $i;
            $s = $d['students'][$i - 1];
            $aSt = ($i % 2 == 1) ? 6 : 4;
            $cells = array();
            foreach ($tabs as $t => $tab) {
                $cn = $colSets[$t][0];
                $cname = $colSets[$t][1];
                $cavg = $colSets[$t][2];
                $crank = $colSets[$t][3];
                $avg = $tab['avg'][$i - 1];
                $cells[] = $this->cStr($cn . $r, $aSt, $i . '.');
                $cells[] = $this->cStr($cname . $r, 7, $s['name']);
                $cells[] = ($avg !== null) ? $this->cNum($cavg . $r, 33, round($avg, 2)) : $this->cBlank($cavg . $r, 33);
                $f = 'IF(' . $cavg . $r . '="","",RANK(' . $cavg . $r . ',$' . $cavg . '$9:$' . $cavg . '$' . $last . '))';
                $cells[] = $this->cForm($crank . $r, 8, $f, $ranks[$t][$i - 1]);
            }
            $rows[] = $this->rowXml($r, $cells, 22.5);
        }
        $ps = '<pageSetup paperSize="9" fitToHeight="0" orientation="portrait"/>';
        $sheet = $this->sheetXml($sp, $rows, array(), $ps);
        $idc = 0;
        $an = array(
            $this->shiftAnchor(str_replace('{{TITLE}}', $this->esc($d['year_short'] . ' Academic Year RANK Sheet'), $sp['anchors'][0]), 0, $idc),
            $this->shiftAnchor($sp['anchors'][1], 0, $idc)
        );
        if ($two) {
            $an[] = $this->shiftAnchor($sp['anchors'][2], 0, $idc);
        }
        return $this->pack('rank_list', $sheet, $this->drawingXml($sp, $an));
    }

    // ------------------------------------------------------------ TRANSFER SHEET
    public function transferSheet($d)
    {
        $sp = $this->loadSpec('transfer_sheet');
        $rows = array();
        $merges = array();
        $an = array();
        $breaks = array();
        $idc = 0;
        $N = count($d['students']);
        $B = 9 + $N + 3;
        $terms = array_slice($d['terms'], 0, 4);
        $gs = $d['class_name'] . ' ' . $d['section_name'];
        $defaults = array('1st Term', '2nd Term', '3rd Term', '4th Term');
        $cols = array('C', 'D', 'E', 'F');
        $nSub = count($d['subjects']);
        foreach ($d['subjects'] as $k => $sub) {
            $o = $k * $B;
            $r6 = $o + 6;
            $r7 = $o + 7;
            $r8 = $o + 8;
            $r9 = $o + 9;
            $rows[] = $this->rowXml($r6, array($this->cStr('A' . $r6, 1, 'Subject  ________________  Academic Year '), $this->cStr('B' . $r6, 16, $sub['name']), $this->cStr('G' . $r6, 0, $d['year'])), 20.25);
            $rows[] = $this->rowXml($r7, array($this->cStr('A' . $r7, 1, 'Grade & Section'), $this->cStr('C' . $r7, 2, $gs)), 17.25);
            $h = array($this->cStr('A' . $r8, 44, 'No'), $this->cStr('B' . $r8, 44, 'Students’ Name'));
            foreach ($cols as $j => $col) {
                $h[] = $this->cStr($col . $r8, 3, isset($terms[$j]) ? $terms[$j]['name'] : $defaults[$j]);
            }
            $h[] = $this->cStr('G' . $r8, 15, 'Yearly Average');
            $rows[] = $this->rowXml($r8, $h, 38.25);
            $p = array($this->cBlank('A' . $r9, 45), $this->cBlank('B' . $r9, 45));
            foreach (array('C', 'D', 'E', 'F', 'G') as $c) {
                $p[] = $this->cNum($c . $r9, 4, 1);
            }
            $rows[] = $this->rowXml($r9, $p, 16.5);
            $merges[] = 'A' . $r8 . ':A' . $r9;
            $merges[] = 'B' . $r8 . ':B' . $r9;
            $i = 0;
            foreach ($d['students'] as $s) {
                $i++;
                $r = $o + 9 + $i;
                $st = ($i % 2 == 1) ? array(5, 6, 12, 7, 7, 7, 7) : array(9, 10, 8, 11, 11, 11, 7);
                $vals = $d['scores'][$s['id']][$sub['id']];
                $cells = array($this->cNum('A' . $r, $st[0], $i), $this->cStr('B' . $r, $st[1], $s['name']));
                $present = array();
                foreach ($cols as $j => $col) {
                    $v = isset($vals[$j]) ? $vals[$j] : null;
                    $ref = $col . $r;
                    if ($v !== null) {
                        $cells[] = $this->cNum($ref, $st[2 + $j], round($v, 2));
                        $present[] = round($v, 2);
                    } else {
                        $cells[] = $this->cBlank($ref, $st[2 + $j]);
                    }
                }
                $avg = count($present) ? round(array_sum($present) / count($present), 2) : null;
                $cells[] = $this->cForm('G' . $r, $st[6], 'IF(COUNT(C' . $r . ':F' . $r . ')=0,"",ROUND(AVERAGE(C' . $r . ':F' . $r . '),2))', $avg);
                $rows[] = $this->rowXml($r, $cells, 18.75);
            }
            $an[] = $this->shiftAnchor(str_replace('{{TITLE}}', $this->esc($d['year_short'] . ' Academic Year Mark Transfer Sheet'), $sp['anchors'][0]), $o, $idc);
            if ($k < $nSub - 1) {
                $breaks[] = $o + $B;
            }
        }
        $height = 5 * 15 + 20.25 + 17.25 + 38.25 + 16.5 + $N * 18.75 + 3 * 15;
        $scale = (int)max(40, min(100, floor(100 * 730 / $height)));
        $ps = '<pageSetup paperSize="9" scale="' . $scale . '" orientation="portrait"/>';
        return $this->pack('transfer_sheet', $this->sheetXml($sp, $rows, $merges, $ps, $breaks), $this->drawingXml($sp, $an));
    }

    // ------------------------------------------------------------ REPORT CARD
    public function reportCard($d)
    {
        $sp = $this->loadSpec('report_card');
        $P = (int)$sp['pitch'];
        $block = $sp['block_rows'];
        $relRows = array_map('intval', array_keys($block));
        sort($relRows);
        $rc = array('L', 'M', 'N', 'O', 'P', 'Q');
        $rows = array();
        $merges = array();
        $an = array();
        $breaks = array();
        $idc = 0;
        $nStud = count($d['students']);
        foreach ($d['students'] as $k => $s) {
            $sh = $P * $k;
            $ov = array();
            $ov['9|C'] = array('s', $s['name']);
            $ov['10|B'] = array('s', preg_replace('/^(grade|class)\s*/i', '', $d['class_name']));
            $ov['10|D'] = array('s', $d['section_name']);
            if ($s['age'] !== null && $s['age'] !== '') {
                $ov['11|B'] = array('n', $s['age']);
            }
            $ov['11|D'] = array('s', $s['gender']);
            $ov['12|D'] = array('s', $d['year']);
            foreach ($rc as $ci => $col) {
                if (!empty($d['col_headers'][$ci])) {
                    $ov['3|' . $col] = array('s', $d['col_headers'][$ci]);
                }
            }
            for ($j = 0; $j < 11; $j++) {
                $ov[(5 + $j) . '|H'] = isset($d['subjects'][$j]) ? array('s', $d['subjects'][$j]['name']) : array('b');
            }
            $stud = $d['card'][$s['id']];
            foreach ($rc as $ci => $col) {
                $colvals = $stud['cols'][$ci];
                for ($j = 0; $j < min(11, count($d['subjects'])); $j++) {
                    $sid = $d['subjects'][$j]['id'];
                    if (isset($colvals[$sid]) && $colvals[$sid] !== null) {
                        $ov[(5 + $j) . '|' . $col] = array('n', round($colvals[$sid], 2));
                    }
                }
                $present = array();
                foreach ($colvals as $v) {
                    if ($v !== null) {
                        $present[] = round($v, 2);
                    }
                }
                $tot = count($present) ? round(array_sum($present), 2) : null;
                $avg = count($present) ? round(array_sum($present) / count($present), 2) : null;
                $rg = $col . (5 + $sh) . ':' . $col . (15 + $sh);
                $ov['16|' . $col] = array('f', 'IF(COUNT(' . $rg . ')=0,"",SUM(' . $rg . '))', $tot);
                $ov['17|' . $col] = array('f', 'IF(COUNT(' . $rg . ')=0,"",ROUND(AVERAGE(' . $rg . '),2))', $avg);
                if ($stud['rank'][$ci] !== null) {
                    $ov['18|' . $col] = array('n', $stud['rank'][$ci]);
                }
            }
            foreach ($relRows as $rel) {
                $rr = $block[(string)$rel];
                $n = $rel + $sh;
                $cells = array();
                foreach ($rr['cells'] as $c) {
                    $ref = $c['r'] . $n;
                    $sid = (int)$c['s'];
                    $key = $rel . '|' . $c['r'];
                    if (!isset($ov[$key])) {
                        $v = $c['v'];
                        if ($v === null) {
                            $cells[] = $this->cBlank($ref, $sid);
                        } elseif (is_string($v)) {
                            $cells[] = $this->cStr($ref, $sid, $v);
                        } else {
                            $cells[] = $this->cNum($ref, $sid, $v);
                        }
                        continue;
                    }
                    $o = $ov[$key];
                    if ($o[0] == 's') {
                        $cells[] = $this->cStr($ref, $sid, $o[1]);
                    } elseif ($o[0] == 'b') {
                        $cells[] = $this->cBlank($ref, $sid);
                    } elseif ($o[0] == 'n') {
                        $cells[] = $this->cNum($ref, $sid, $o[1]);
                    } else {
                        $cells[] = $this->cForm($ref, $sid, $o[1], $o[2]);
                    }
                }
                $rows[] = $this->rowXml($n, $cells, $rr['ht']);
            }
            foreach ($sp['block_merges'] as $m) {
                $merges[] = preg_replace_callback('/\d+/', function ($mm) use ($sh) {
                    return (string)((int)$mm[0] + $sh);
                }, $m);
            }
            foreach ($sp['anchors'] as $a) {
    // blank only the "2nd Quarter" line, keep the teacher's comment, signature and parent lines
    $a = preg_replace(
        '/<a:p>(?:(?!<a:p>).)*?<a:t>2<\/a:t>.*?<\/a:p>/s',
        '<a:p><a:endParaRPr lang="en-US" sz="1200"/></a:p>',
        $a,
        1
    );
    $an[] = $this->shiftAnchor($a, $sh, $idc);
}
            if ($k < $nStud - 1) {
                $breaks[] = $P * ($k + 1);
            }
        }
        return $this->pack('report_card', $this->sheetXml($sp, $rows, $merges, $sp['page_setup'], $breaks), $this->drawingXml($sp, $an));
    }
}
