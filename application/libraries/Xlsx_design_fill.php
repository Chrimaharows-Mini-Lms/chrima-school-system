<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Fills a user-uploaded Excel design ("template") with real data.
 *
 * The design is an ordinary .xlsx file whose cells contain {{placeholders}}.
 * - Cells outside the repeating row get "global" values ({{class}}, {{year}} ...).
 * - The first row that contains a "repeat" placeholder ({{name}}, {{average}} ...) is copied once per
 *   item (student / subject) and the rows below it move down.
 * - Mode "perItem" creates one sheet per item (one per subject, one per student).
 * All fonts, colours, borders, column widths, merged cells and images of the design are kept.
 */
class Xlsx_design_fill
{
    const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    const RNS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    const PR = 'http://schemas.openxmlformats.org/package/2006/relationships';
    const CT = 'http://schemas.openxmlformats.org/package/2006/content-types';
    const TOK = '/\{\{\s*(\w+)\s*\}\}/u';

    private $usedNames = array();

    // ------------------------------------------------------------ DOM helpers
    private function kids($el, $name)
    {
        $out = array();
        foreach ($el->childNodes as $n) {
            if ($n->nodeType === XML_ELEMENT_NODE && $n->localName === $name) {
                $out[] = $n;
            }
        }
        return $out;
    }

    private function clearKids($el)
    {
        while ($el->firstChild) {
            $el->removeChild($el->firstChild);
        }
    }

    private function cellText($c)
    {
        if ($c->getAttribute('t') !== 'inlineStr') {
            return null;
        }
        return $c->textContent;
    }

    private function setInline($dom, $c, $text)
    {
        $this->clearKids($c);
        $c->setAttribute('t', 'inlineStr');
        $is = $dom->createElementNS(self::NS, 'is');
        $t = $dom->createElementNS(self::NS, 't');
        $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
        $t->appendChild($dom->createTextNode($text));
        $is->appendChild($t);
        $c->appendChild($is);
    }

    private function setNum($dom, $c, $v)
    {
        $this->clearKids($c);
        $c->removeAttribute('t');
        $s = (floor($v) == $v) ? (string)(int)$v : rtrim(rtrim(number_format((float)$v, 4, '.', ''), '0'), '.');
        $c->appendChild($dom->createElementNS(self::NS, 'v', $s));
    }

    private function valueText($v)
    {
        if ($v === null) {
            return '';
        }
        if (is_float($v)) {
            return rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.');
        }
        return (string)$v;
    }

    private function subst($dom, $c, $vals)
    {
        $txt = $this->cellText($c);
        if ($txt === null || strpos($txt, '{{') === false) {
            return;
        }
        if (preg_match('/^\{\{\s*(\w+)\s*\}\}$/u', trim($txt), $m) && array_key_exists($m[1], $vals)) {
            $v = $vals[$m[1]];
            if (is_int($v) || is_float($v)) {
                $this->setNum($dom, $c, $v);
                return;
            }
            if ($v === null || $v === '') {
                $this->clearKids($c);
                $c->removeAttribute('t');
                return;
            }
        }
        $self = $this;
        $out = preg_replace_callback(self::TOK, function ($mm) use ($vals, $self) {
            return array_key_exists($mm[1], $vals) ? $self->valueText($vals[$mm[1]]) : '';
        }, $txt);
        $this->setInline($dom, $c, $out);
    }

    // valueText is used inside a closure, so it must be callable from there
    public function valueTextPublic($v)
    {
        return $this->valueText($v);
    }

    private function shiftRef($ref, $dy)
    {
        return preg_replace_callback('/([A-Z]+)(\d+)/', function ($m) use ($dy) {
            return $m[1] . ((int)$m[2] + $dy);
        }, $ref);
    }

    private function rowOf($ref)
    {
        preg_match('/\d+/', $ref, $m);
        return (int)$m[0];
    }

    private function toInline($dom, $sst)
    {
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('m', self::NS);
        foreach ($xp->query('//m:c[@t="s"]') as $c) {
            $vs = $this->kids($c, 'v');
            $txt = (count($vs) && isset($sst[(int)$vs[0]->textContent])) ? $sst[(int)$vs[0]->textContent] : '';
            $this->setInline($dom, $c, $txt);
        }
    }

    // ------------------------------------------------------------ fill one sheet
    private function fillSheet($dom, $glob, $items, $repeatKeys)
    {
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('m', self::NS);
        $sdList = $xp->query('//m:sheetData');
        if (!$sdList->length) {
            return;
        }
        $sd = $sdList->item(0);
        $rows = $this->kids($sd, 'row');

        $rep = null;
        foreach ($rows as $r) {
            foreach ($this->kids($r, 'c') as $c) {
                $t = $this->cellText($c);
                if ($t === null) {
                    continue;
                }
                if (preg_match_all(self::TOK, $t, $mm)) {
                    foreach ($mm[1] as $name) {
                        if (in_array($name, $repeatKeys, true)) {
                            $rep = $r;
                            break 3;
                        }
                    }
                }
            }
        }

        // global values everywhere except the repeating row
        foreach ($rows as $r) {
            if ($rep !== null && $r === $rep) {
                continue;
            }
            $r->removeAttribute('spans');
            foreach ($this->kids($r, 'c') as $c) {
                $this->subst($dom, $c, $glob);
            }
        }

        if ($rep !== null && $items !== null) {
            $rn = (int)$rep->getAttribute('r');
            $N = count($items);
            $dy = $N - 1;
            $mcList = $xp->query('//m:mergeCells');
            $merges = $mcList->length ? $mcList->item(0) : null;
            $repMerges = array();
            if ($merges !== null) {
                foreach ($this->kids($merges, 'mergeCell') as $m) {
                    $ref = $m->getAttribute('ref');
                    $parts = explode(':', $ref);
                    $ra = $this->rowOf($parts[0]);
                    $rb = $this->rowOf(isset($parts[1]) ? $parts[1] : $parts[0]);
                    if ($ra == $rn && $rb == $rn) {
                        $repMerges[] = $ref;
                        $merges->removeChild($m);
                    } elseif ($ra > $rn) {
                        $m->setAttribute('ref', $this->shiftRef($ref, $dy));
                    }
                }
            }
            foreach ($rows as $r) {
                $n = (int)$r->getAttribute('r');
                if ($n > $rn) {
                    $r->setAttribute('r', (string)($n + $dy));
                    foreach ($this->kids($r, 'c') as $c) {
                        $c->setAttribute('r', $this->shiftRef($c->getAttribute('r'), $dy));
                    }
                }
            }
            foreach ($items as $i => $it) {
                $r2 = $rep->cloneNode(true);
                $n = $rn + $i;
                $r2->setAttribute('r', (string)$n);
                $r2->removeAttribute('spans');
                $vals = array_merge($glob, $it);
                foreach ($this->kids($r2, 'c') as $c) {
                    $c->setAttribute('r', $this->shiftRef($c->getAttribute('r'), $n - $rn));
                    $this->subst($dom, $c, $vals);
                }
                $sd->insertBefore($r2, $rep);
                if ($merges !== null) {
                    foreach ($repMerges as $mr) {
                        $mc = $dom->createElementNS(self::NS, 'mergeCell');
                        $mc->setAttribute('ref', $this->shiftRef($mr, $n - $rn));
                        $merges->appendChild($mc);
                    }
                }
            }
            $sd->removeChild($rep);
            if ($merges !== null) {
                $cnt = count($this->kids($merges, 'mergeCell'));
                if ($cnt === 0) {
                    $merges->parentNode->removeChild($merges);
                } else {
                    $merges->setAttribute('count', (string)$cnt);
                }
            }
        }
        $dim = $xp->query('//m:dimension');
        if ($dim->length) {
            $dim->item(0)->parentNode->removeChild($dim->item(0));
        }
    }

    private function uniqueName($name, $i)
    {
        $n = preg_replace('/[\[\]:*?\/\\\\]/u', '', (string)$name);
        $n = mb_substr($n, 0, 31, 'UTF-8');
        if ($n === '') {
            $n = 'Sheet' . ($i + 1);
        }
        $base = $n;
        $k = 2;
        while (isset($this->usedNames[mb_strtolower($n, 'UTF-8')])) {
            $n = mb_substr($base, 0, 28, 'UTF-8') . '_' . $k;
            $k++;
        }
        $this->usedNames[mb_strtolower($n, 'UTF-8')] = true;
        return $n;
    }

    private function loadDom($xml)
    {
        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = true;
        if (!@$dom->loadXML($xml)) {
            throw new Exception('The uploaded Excel design could not be read.');
        }
        return $dom;
    }

    private function dropPart(&$files, $name)
    {
        unset($files[$name]);
    }

    // ------------------------------------------------------------ main entry
    /**
     * @param string $templatePath uploaded .xlsx design
     * @param array  $globList     list of associative arrays (1 entry for a single sheet, N for perItem)
     * @param array  $repeatLists  list (same length) of item lists for the repeating row (or null)
     * @param array  $repeatKeys   placeholder names that mark the repeating row
     * @param array  $names        sheet names (perItem)
     * @return string xlsx binary
     */
    public function fill($templatePath, $globList, $repeatLists, $repeatKeys, $names = array())
    {
        if (!class_exists('ZipArchive')) {
            throw new Exception('The PHP zip extension is required to use custom designs.');
        }
        $this->usedNames = array();
        $zin = new ZipArchive();
        if ($zin->open($templatePath) !== true) {
            throw new Exception('The uploaded design is not a valid .xlsx file.');
        }
        $files = array();
        for ($i = 0; $i < $zin->numFiles; $i++) {
            $nm = $zin->getNameIndex($i);
            if (substr($nm, -1) === '/') {
                continue;
            }
            $files[$nm] = $zin->getFromIndex($i);
        }
        $zin->close();
        if (!isset($files['xl/workbook.xml']) || !isset($files['xl/_rels/workbook.xml.rels'])) {
            throw new Exception('The uploaded design is not a valid .xlsx file.');
        }

        $sst = array();
        if (isset($files['xl/sharedStrings.xml'])) {
            $sd = $this->loadDom($files['xl/sharedStrings.xml']);
            $sxp = new DOMXPath($sd);
            $sxp->registerNamespace('m', self::NS);
            foreach ($sxp->query('//m:si') as $si) {
                $txt = '';
                foreach ($sxp->query('.//m:t[not(ancestor::m:rPh)]', $si) as $t) {
                    $txt .= $t->textContent;
                }
                $sst[] = $txt;
            }
        }

        $wb = $this->loadDom($files['xl/workbook.xml']);
        $wxp = new DOMXPath($wb);
        $wxp->registerNamespace('m', self::NS);
        $sheetEls = $wxp->query('//m:sheets/m:sheet');
        if (!$sheetEls->length) {
            throw new Exception('The design has no worksheet.');
        }
        $s0 = $sheetEls->item(0);
        $rels = $this->loadDom($files['xl/_rels/workbook.xml.rels']);
        $relTarget = array();
        foreach ($rels->getElementsByTagName('Relationship') as $r) {
            $relTarget[$r->getAttribute('Id')] = $r->getAttribute('Target');
        }
        $rid0 = $s0->getAttributeNS(self::RNS, 'id');
        if (!isset($relTarget[$rid0])) {
            throw new Exception('The design worksheet could not be located.');
        }
        $target = ltrim($relTarget[$rid0], '/');
        $sheetPath = (strpos($target, 'xl/') === 0) ? $target : 'xl/' . $target;
        if (!isset($files[$sheetPath])) {
            throw new Exception('The design worksheet could not be located.');
        }

        $base = $this->loadDom($files[$sheetPath]);
        $this->toInline($base, $sst);
        $baseXml = $base->saveXML();

        $ct = $this->loadDom($files['[Content_Types].xml']);
        $sheetsParent = $s0->parentNode;
        $relPath = str_replace('worksheets/', 'worksheets/_rels/', $sheetPath) . '.rels';
        $srels = isset($files[$relPath]) ? $this->loadDom($files[$relPath]) : null;

        foreach ($globList as $i => $g) {
            $dom = $this->loadDom($baseXml);
            $this->fillSheet($dom, $g, isset($repeatLists[$i]) ? $repeatLists[$i] : null, $repeatKeys);
            $nm = $this->uniqueName(isset($names[$i]) ? $names[$i] : '', $i);
            if ($i === 0) {
                $files[$sheetPath] = $dom->saveXML();
                $s0->setAttribute('name', $nm);
                continue;
            }
            $part = 'xl/worksheets/sheet' . (900 + $i) . '.xml';
            $xp = new DOMXPath($dom);
            $xp->registerNamespace('m', self::NS);
            foreach ($xp->query('//m:sheetViews/m:sheetView') as $sv) {
                $sv->removeAttribute('tabSelected');
            }
            foreach (array('legacyDrawing', 'legacyDrawingHF', 'picture') as $tag) {
                foreach ($xp->query('//m:' . $tag) as $el) {
                    $el->parentNode->removeChild($el);
                }
            }
            foreach ($xp->query('//m:pageSetup') as $ps) {
                $ps->removeAttributeNS(self::RNS, 'id');
            }
            $hasDrawing = false;
            if ($srels !== null) {
                $newRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<Relationships xmlns="' . self::PR . '">';
                foreach ($srels->getElementsByTagName('Relationship') as $r) {
                    if (substr($r->getAttribute('Type'), -8) !== '/drawing') {
                        continue;
                    }
                    $tgt = $r->getAttribute('Target');
                    $dsrc = (strpos($tgt, '../') === 0) ? 'xl/' . substr($tgt, 3) : ltrim($tgt, '/');
                    if (!isset($files[$dsrc])) {
                        continue;
                    }
                    $dnew = 'xl/drawings/drawing' . (900 + $i) . '.xml';
                    $files[$dnew] = $files[$dsrc];
                    $drel = str_replace('drawings/', 'drawings/_rels/', $dsrc) . '.rels';
                    if (isset($files[$drel])) {
                        $files[str_replace('drawings/', 'drawings/_rels/', $dnew) . '.rels'] = $files[$drel];
                    }
                    $ov = $ct->createElementNS(self::CT, 'Override');
                    $ov->setAttribute('PartName', '/' . $dnew);
                    $ov->setAttribute('ContentType', 'application/vnd.openxmlformats-officedocument.drawing+xml');
                    $ct->documentElement->appendChild($ov);
                    $newRels .= '<Relationship Id="' . $r->getAttribute('Id') . '" Type="' . $r->getAttribute('Type') . '" Target="../drawings/drawing' . (900 + $i) . '.xml"/>';
                    $hasDrawing = true;
                }
                $newRels .= '</Relationships>';
                if ($hasDrawing) {
                    $files['xl/worksheets/_rels/sheet' . (900 + $i) . '.xml.rels'] = $newRels;
                }
            }
            if (!$hasDrawing) {
                foreach ($xp->query('//m:drawing') as $el) {
                    $el->parentNode->removeChild($el);
                }
            }
            $files[$part] = $dom->saveXML();

            $rid = 'rIdFill' . $i;
            $rel = $rels->createElementNS(self::PR, 'Relationship');
            $rel->setAttribute('Id', $rid);
            $rel->setAttribute('Type', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet');
            $rel->setAttribute('Target', 'worksheets/sheet' . (900 + $i) . '.xml');
            $rels->documentElement->appendChild($rel);
            $ov = $ct->createElementNS(self::CT, 'Override');
            $ov->setAttribute('PartName', '/' . $part);
            $ov->setAttribute('ContentType', 'application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml');
            $ct->documentElement->appendChild($ov);
            $el = $wb->createElementNS(self::NS, 'sheet');
            $el->setAttribute('name', $nm);
            $el->setAttribute('sheetId', (string)(900 + $i));
            $el->setAttributeNS(self::RNS, 'r:id', $rid);
            $sheetsParent->appendChild($el);
        }

        // calcChain would be stale after rows moved - drop it
        unset($files['xl/calcChain.xml']);
        foreach (iterator_to_array($ct->getElementsByTagName('Override')) as $o) {
            if ($o->getAttribute('PartName') === '/xl/calcChain.xml') {
                $o->parentNode->removeChild($o);
            }
        }
        foreach (iterator_to_array($rels->getElementsByTagName('Relationship')) as $r) {
            if (substr($r->getAttribute('Type'), -10) === '/calcChain') {
                $r->parentNode->removeChild($r);
            }
        }
        // defined names (print areas) may point to the old sheet layout
        foreach (iterator_to_array($wb->getElementsByTagName('definedNames')) as $dn) {
            $dn->parentNode->removeChild($dn);
        }
        $files['xl/workbook.xml'] = $wb->saveXML();
        $files['xl/_rels/workbook.xml.rels'] = $rels->saveXML();
        $files['[Content_Types].xml'] = $ct->saveXML();

        $tmp = tempnam(sys_get_temp_dir(), 'xdf');
        $zo = new ZipArchive();
        if ($zo->open($tmp, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            throw new Exception('Could not create the Excel file.');
        }
        foreach ($files as $n => $b) {
            $zo->addFromString($n, $b);
        }
        $zo->close();
        $bin = file_get_contents($tmp);
        @unlink($tmp);
        return $bin;
    }
}
