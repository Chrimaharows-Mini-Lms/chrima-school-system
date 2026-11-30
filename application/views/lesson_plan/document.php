<?php
/* Read-only rendering of a lesson plan, laid out like the school's paper/Excel form.
 * Vars: $plan, $groups, $school, $year, optional $show_progress */
$e = function ($v) { return html_escape((string)$v); };
$f = $plan['form'];
$rows = isset($f['rows']) && is_array($f['rows']) ? $f['rows'] : array();
$g = function ($k) use ($f, $e) { return isset($f[$k]) ? $e($f[$k]) : ''; };
$line = function ($v, $w = '') use ($e) { return '<span class="lp-line" style="' . ($w ? 'min-width:' . $w . ';' : '') . '">' . $e($v) . '&nbsp;</span>'; };
$nl = function ($v) use ($e) { return nl2br($e($v)); };
$prog = isset($show_progress) && $show_progress ? $plan['prog'] : array();
?>
<style>
.lp-doc{font-family:"Times New Roman","Nyala","Abyssinica SIL",serif;font-size:13px;color:#000}
.lp-doc h3{text-align:center;font-weight:bold;margin:6px 0 10px}
.lp-doc .lp-line{display:inline-block;border-bottom:1px solid #000;min-width:140px;padding:0 4px}
.lp-doc table.lp-grid{width:100%;border-collapse:collapse;margin:8px 0}
.lp-doc table.lp-grid th,.lp-doc table.lp-grid td{border:1px solid #000;padding:4px;vertical-align:top;font-size:12px}
.lp-doc table.lp-grid th{background:#f0f0f0;text-align:center}
.lp-doc .lp-p{margin:5px 0}
.lp-doc .lp-sub{font-weight:bold;font-size:11px}
.lp-doc .lp-chk{display:block;font-size:11px}
</style>
<div class="lp-doc">
<?php if ($plan['lang'] === 'am'): ?>
    <h3><?=$e($school)?> ሳምንታዊ የትምህርት ዕቅድ <?=$e($year)?></h3>
    <div class="lp-p">የመምህሩ ስም: <?=$line($g('teacher_name') ? $f['teacher_name'] : '', '200px')?>
        &nbsp; የትምህርት አይነት: <?=$line(isset($f['subject']) ? $f['subject'] : '', '140px')?>
        &nbsp; ክፍል (ሴክሽን): <?=$line(isset($f['class_section']) ? $f['class_section'] : '', '120px')?></div>
    <div class="lp-p">የዕቅድ ቀናት: ከ <?=$line(isset($f['date_from']) ? $f['date_from'] : '', '90px')?> እስከ <?=$line(isset($f['date_to']) ? $f['date_to'] : '', '90px')?>
        &nbsp; የክፍለ ጊዜ ሰዓት: <?=$line(isset($f['class_time']) ? $f['class_time'] : '', '100px')?></div>
    <div class="lp-p">ማጣቀሻ መጽሐፍ: <?=$line(isset($f['reference_book']) ? $f['reference_book'] : '', '400px')?></div>
    <table class="lp-grid">
        <tr><th style="width:7%">ቀን እና ገጽ</th><th style="width:11%">ዋና ርዕስ</th><th style="width:11%">ዓላማ(ዎች)</th><th style="width:5%">ሰዓት</th>
            <th style="width:24%">የመምህር ተግባራት</th><th style="width:20%">የተማሪዎች ተግባር</th><th style="width:20%">የማስተማር ስነ ዘዴ</th><th style="width:6%">የትምህርት መርጃ ማሳያ</th><th style="width:6%">ምርመራ</th></tr>
        <?php foreach ($rows as $i => $r): ?>
        <tr>
            <td><?=$nl(isset($r['date_page']) ? $r['date_page'] : '')?></td>
            <td><?=$nl(isset($r['main_topic']) ? $r['main_topic'] : '')?></td>
            <td><?=$nl(isset($r['objectives']) ? $r['objectives'] : '')?></td>
            <td><?=$e(isset($r['time']) ? $r['time'] : '')?></td>
            <?php foreach (array('teacher', 'students', 'methods') as $sec): ?>
            <td>
                <?php foreach ($groups[$sec]['groups'] as $key => $def):
                    $sel = isset($r[$key]) && is_array($r[$key]) ? $r[$key] : array(); ?>
                    <span class="lp-sub"><?=$e($def[0])?>:</span>
                    <?php foreach ($def[1] as $opt): ?><span class="lp-chk"><?=in_array($opt, $sel, true) ? '&#9745;' : '&#9744;'?> <?=$e($opt)?></span><?php endforeach; ?>
                    <span class="lp-chk"><?=$e($groups['other_label'])?>: <?=$e(isset($r[$key . '_other']) ? $r[$key . '_other'] : '')?></span>
                <?php endforeach; ?>
            </td>
            <?php endforeach; ?>
            <td><?=$nl(isset($r['aids']) ? $r['aids'] : '')?></td>
            <td><?=$nl(isset($r['remark']) ? $r['remark'] : '')?></td>
        </tr>
        <?php if (!empty($show_progress)): $p = isset($prog[$i]) ? $prog[$i] : array(); ?>
        <tr><td colspan="9" style="background:#fafafa"><strong><?=!empty($p['done']) ? '&#9745; ተምሯል (taught)' : '&#9744; not yet taught'?></strong> <?=$e(isset($p['note']) ? $p['note'] : '')?></td></tr>
        <?php endif; ?>
        <?php endforeach; ?>
    </table>
    <div class="lp-p">ልዩ ፍላጎት ላላቸው ተማሪዎች የሚደረግ ድጋፍ: <?=$line(isset($f['special_support']) ? $f['special_support'] : '', '420px')?></div>
    <div class="lp-p">በትምህርት አቀባበላቸው: </div>
    <div class="lp-p">ዝቅ ባለ ደረጃ ላሉ: <?=$line(isset($f['support_low']) ? $f['support_low'] : '', '420px')?></div>
    <div class="lp-p">በመካከለኛ ደረጃ ላሉ: <?=$line(isset($f['support_mid']) ? $f['support_mid'] : '', '420px')?></div>
    <div class="lp-p">ላቅ ባለ ደረጃ ላሉ: <?=$line(isset($f['support_high']) ? $f['support_high'] : '', '420px')?></div>
    <div class="lp-p">የመምህር ስም: <?=$line(isset($f['sign_teacher_name']) ? $f['sign_teacher_name'] : '', '160px')?> ቀን: <?=$line(isset($f['sign_teacher_date']) ? $f['sign_teacher_date'] : '', '90px')?> ፊርማ: <?=$line(isset($f['sign_teacher']) ? $f['sign_teacher'] : '', '110px')?></div>
    <div class="lp-p">ም/ር/መምህር ስም: <?=$line(isset($f['sign_vp_name']) ? $f['sign_vp_name'] : '', '160px')?> ቀን: <?=$line(isset($f['sign_vp_date']) ? $f['sign_vp_date'] : '', '90px')?> ፊርማ: <?=$line(isset($f['sign_vp']) ? $f['sign_vp'] : '', '110px')?></div>
    <div class="lp-p">አስተያየት: <?=$line(isset($f['comment']) ? $f['comment'] : '', '480px')?></div>
    <div class="lp-p">መምህራን ካስተማሩ በኋላ ራሳቸውን የሚመዝኑበት: <?=$line(isset($f['self_eval']) ? $f['self_eval'] : '', '360px')?></div>

<?php else: ?>
    <h3><?=$e($school)?> WEEKLY LESSON PLAN <?=$e($year)?></h3>
    <div class="lp-p">Teacher's name: <?=$line(isset($f['teacher_name']) ? $f['teacher_name'] : '', '180px')?>
        &nbsp; subject <?=$line(isset($f['subject']) ? $f['subject'] : '', '130px')?>
        &nbsp; Week <?=$line(isset($f['week']) ? $f['week'] : '', '130px')?>
        &nbsp; Date and day <?=$line(isset($f['date_day']) ? $f['date_day'] : '', '120px')?></div>
    <div class="lp-p">unit and topics <?=$line(isset($f['unit_topics']) ? $f['unit_topics'] : '', '520px')?></div>
    <div class="lp-p">The lesson helps learner's <?=$line(isset($f['helps_learner']) ? $f['helps_learner'] : '', '480px')?></div>
    <div class="lp-p">Competency: at the end of this lesson the children will be able to:</div>
    <?php for ($k = 0; $k < 3; $k++): ?>
    <div class="lp-p" style="margin-left:20px"><?=($k + 1)?>. <?=$line(isset($f['comp'][$k]) ? $f['comp'][$k] : '', '480px')?></div>
    <?php endfor; ?>
    <table class="lp-grid">
        <tr><th style="width:6%">Date</th><th style="width:5%">Time</th><th style="width:19%">Learning contents</th><th style="width:4%">page</th><th style="width:20%">Teacher activities</th>
            <th style="width:11%">children's activities</th><th style="width:9%">Teaching methods</th><th style="width:9%">Teaching aids</th><th style="width:9%">Assessment</th><th style="width:8%">Remark</th></tr>
        <?php foreach ($rows as $i => $r): ?>
        <tr>
            <td><?=$nl(isset($r['date']) ? $r['date'] : '')?></td>
            <td><?=$e(isset($r['time']) ? $r['time'] : '')?></td>
            <td><strong>Topics:</strong> <?=$nl(isset($r['topics']) ? $r['topics'] : '')?><br><strong>competence (learning objectives): at the end of the lesson, the student will be able to:-</strong><br><?=$nl(isset($r['competence']) ? $r['competence'] : '')?></td>
            <td><?=$e(isset($r['page']) ? $r['page'] : '')?></td>
            <td><strong>Starter (Motivation &amp; Introduction)</strong><br><?=$nl(isset($r['starter']) ? $r['starter'] : '')?><br>
                <strong>Main activities (presentation)</strong><br><?=$nl(isset($r['main']) ? $r['main'] : '')?><br>
                <strong>concluding Activities</strong><br><?=$nl(isset($r['concluding']) ? $r['concluding'] : '')?></td>
            <td><?=$nl(isset($r['children']) ? $r['children'] : '')?></td>
            <td><?=$nl(isset($r['methods']) ? $r['methods'] : '')?></td>
            <td><?=$nl(isset($r['aids']) ? $r['aids'] : '')?></td>
            <td><?=$nl(isset($r['assessment']) ? $r['assessment'] : '')?></td>
            <td><?=$nl(isset($r['remark']) ? $r['remark'] : '')?></td>
        </tr>
        <?php if (!empty($show_progress)): $p = isset($prog[$i]) ? $prog[$i] : array(); ?>
        <tr><td colspan="10" style="background:#fafafa"><strong><?=!empty($p['done']) ? '&#9745; Taught' : '&#9744; Not yet taught'?></strong> <?=$e(isset($p['note']) ? $p['note'] : '')?></td></tr>
        <?php endif; ?>
        <?php endforeach; ?>
    </table>
    <div class="lp-p">support learners of special need students <?=$line(isset($f['special_support']) ? $f['special_support'] : '', '420px')?></div>
    <div class="lp-p">slow learners <?=$line(isset($f['slow']) ? $f['slow'] : '', '520px')?></div>
    <div class="lp-p">Medium learners <?=$line(isset($f['medium']) ? $f['medium'] : '', '500px')?></div>
    <div class="lp-p">Fast learners <?=$line(isset($f['fast']) ? $f['fast'] : '', '520px')?></div>
    <div class="lp-p">Teachers name <?=$line(isset($f['sign_teacher_name']) ? $f['sign_teacher_name'] : '', '180px')?> Sign <?=$line(isset($f['sign_teacher']) ? $f['sign_teacher'] : '', '110px')?> Date <?=$line(isset($f['sign_teacher_date']) ? $f['sign_teacher_date'] : '', '90px')?></div>
    <div class="lp-p">V/principal <?=$line(isset($f['sign_vp_name']) ? $f['sign_vp_name'] : '', '180px')?> Sign <?=$line(isset($f['sign_vp']) ? $f['sign_vp'] : '', '110px')?> Date <?=$line(isset($f['sign_vp_date']) ? $f['sign_vp_date'] : '', '90px')?></div>
    <div class="lp-p">Comment <?=$line(isset($f['comment']) ? $f['comment'] : '', '520px')?></div>
<?php endif; ?>
</div>
