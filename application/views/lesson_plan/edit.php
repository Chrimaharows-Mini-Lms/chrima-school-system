<?php
$e = function ($v) { return html_escape((string)$v); };
$f = $plan['form'];
$am = ($plan['lang'] === 'am');
$rows = !empty($f['rows']) ? $f['rows'] : array(array());
$v = function ($arr, $k) use ($e) { return isset($arr[$k]) ? $e($arr[$k]) : ''; };

$input = function ($name, $label, $val, $cls = 'col-md-3') use ($e) {
    return '<div class="' . $cls . ' form-group"><label class="control-label">' . $e($label) . '</label><input type="text" class="form-control" name="' . $e($name) . '" value="' . $e($val) . '"></div>';
};
$area = function ($name, $label, $val, $rowsN = 3, $cls = 'col-md-4') use ($e) {
    return '<div class="' . $cls . ' form-group"><label class="control-label">' . $e($label) . '</label><textarea class="form-control" rows="' . $rowsN . '" name="' . $e($name) . '">' . $e($val) . '</textarea></div>';
};

$rowHtml = function ($i, $r) use ($am, $groups, $e, $input, $area, $v) {
    $p = 'f[rows][' . $i . ']';
    $h = '<div class="panel panel-default lp-row"><div class="panel-heading clearfix"><strong>Lesson <span class="lp-num"></span></strong>'
        . '<button type="button" class="btn btn-danger btn-xs pull-right lp-remove"><i class="fas fa-trash"></i> Remove</button></div><div class="panel-body"><div class="row">';
    if ($am) {
        $h .= $input($p . '[date_page]', 'ቀን እና ገጽ', isset($r['date_page']) ? $r['date_page'] : '', 'col-md-2');
        $h .= $input($p . '[time]', 'ሰዓት', isset($r['time']) ? $r['time'] : '', 'col-md-2');
        $h .= $area($p . '[main_topic]', 'ዋና ርዕስ', isset($r['main_topic']) ? $r['main_topic'] : '', 2, 'col-md-4');
        $h .= $area($p . '[objectives]', 'ዓላማ(ዎች)', isset($r['objectives']) ? $r['objectives'] : '', 2, 'col-md-4');
        $h .= '</div><div class="row">';
        foreach (array('teacher', 'students', 'methods') as $sec) {
            $h .= '<div class="col-md-4"><h5><strong>' . $e($groups[$sec]['label']) . '</strong></h5>';
            foreach ($groups[$sec]['groups'] as $key => $def) {
                $sel = isset($r[$key]) && is_array($r[$key]) ? $r[$key] : array();
                $h .= '<div class="mb-sm"><span class="text-muted">' . $e($def[0]) . '</span>';
                foreach ($def[1] as $opt) {
                    $h .= '<div class="checkbox-custom checkbox-default" style="margin:2px 0"><input type="checkbox" id="' . $e($p . $key . $opt) . '" name="' . $e($p . '[' . $key . '][]') . '" value="' . $e($opt) . '"' . (in_array($opt, $sel, true) ? ' checked' : '') . '><label for="' . $e($p . $key . $opt) . '">' . $e($opt) . '</label></div>';
                }
                $h .= '<input type="text" class="form-control input-sm" placeholder="' . $e($groups['other_label']) . '" name="' . $e($p . '[' . $key . '_other]') . '" value="' . $v($r, $key . '_other') . '"></div>';
            }
            $h .= '</div>';
        }
        $h .= '</div><div class="row">';
        $h .= $area($p . '[aids]', 'የትምህርት መርጃ ማሳያ', isset($r['aids']) ? $r['aids'] : '', 2, 'col-md-6');
        $h .= $area($p . '[remark]', 'ምርመራ', isset($r['remark']) ? $r['remark'] : '', 2, 'col-md-6');
    } else {
        $h .= $input($p . '[date]', 'Date', isset($r['date']) ? $r['date'] : '', 'col-md-2');
        $h .= $input($p . '[time]', 'Time', isset($r['time']) ? $r['time'] : '', 'col-md-2');
        $h .= $input($p . '[page]', 'page', isset($r['page']) ? $r['page'] : '', 'col-md-2');
        $h .= '</div><div class="row">';
        $h .= $area($p . '[topics]', 'Learning contents - Topics', isset($r['topics']) ? $r['topics'] : '', 3, 'col-md-6');
        $h .= $area($p . '[competence]', 'Competence (learning objectives): at the end of the lesson, the student will be able to:', isset($r['competence']) ? $r['competence'] : '', 3, 'col-md-6');
        $h .= '</div><div class="row">';
        $h .= $area($p . '[starter]', 'Teacher activities - Starter (Motivation & Introduction)', isset($r['starter']) ? $r['starter'] : '', 3, 'col-md-4');
        $h .= $area($p . '[main]', 'Teacher activities - Main activities (presentation)', isset($r['main']) ? $r['main'] : '', 3, 'col-md-4');
        $h .= $area($p . '[concluding]', 'Teacher activities - Concluding activities', isset($r['concluding']) ? $r['concluding'] : '', 3, 'col-md-4');
        $h .= '</div><div class="row">';
        $h .= $area($p . '[children]', "Children's activities", isset($r['children']) ? $r['children'] : '', 3, 'col-md-3');
        $h .= $area($p . '[methods]', 'Teaching methods', isset($r['methods']) ? $r['methods'] : '', 3, 'col-md-3');
        $h .= $area($p . '[aids]', 'Teaching aids', isset($r['aids']) ? $r['aids'] : '', 3, 'col-md-2');
        $h .= $area($p . '[assessment]', 'Assessment', isset($r['assessment']) ? $r['assessment'] : '', 3, 'col-md-2');
        $h .= $area($p . '[remark]', 'Remark', isset($r['remark']) ? $r['remark'] : '', 3, 'col-md-2');
    }
    return $h . '</div></div></div>';
};
?>
<div class="row"><div class="col-md-12">
<section class="panel">
    <header class="panel-heading">
        <h4 class="panel-title"><i class="fas fa-edit"></i> <?=$am ? 'ሳምንታዊ የትምህርት ዕቅድ (አማርኛ)' : 'Weekly Lesson Plan (English)'?>
            <span class="label label-<?=$this->lesson_plan_model->statusClass($plan['status'])?> ml-sm"><?=$e($this->lesson_plan_model->statusLabel($plan['status']))?></span></h4>
    </header>
    <?php echo form_open('lesson_plan/save', array('id' => 'lpForm')); ?>
    <input type="hidden" name="id" value="<?=$plan['id']?>">
    <div class="panel-body">
        <?php if ($plan['status'] === 'returned' && !empty($plan['admin_comment'])): ?>
        <div class="alert alert-warning"><strong>Returned by the admin - please fix and submit again:</strong><br><?=nl2br($e($plan['admin_comment']))?></div>
        <?php endif; ?>
        <p class="text-muted">Week of <?=$e($plan['week_start'])?> to <?=$e($plan['week_end'])?>. Add one "lesson" block for every lesson / day of the week.</p>
        <div class="row">
            <?php echo $input('f[teacher_name]', $am ? 'የመምህሩ ስም' : "Teacher's name", isset($f['teacher_name']) ? $f['teacher_name'] : ''); ?>
            <?php echo $input('f[subject]', $am ? 'የትምህርት አይነት' : 'Subject', isset($f['subject']) ? $f['subject'] : ''); ?>
            <?php if ($am): ?>
                <?php echo $input('f[class_section]', 'ክፍል (ሴክሽን)', isset($f['class_section']) ? $f['class_section'] : ''); ?>
                <?php echo $input('f[class_time]', 'የክፍለ ጊዜ ሰዓት', isset($f['class_time']) ? $f['class_time'] : ''); ?>
                <div class="col-md-3 form-group"><label class="control-label">የዕቅድ ቀናት: ከ</label><input type="date" class="form-control" name="f[date_from]" value="<?=$v($f, 'date_from')?>"></div>
                <div class="col-md-3 form-group"><label class="control-label">እስከ</label><input type="date" class="form-control" name="f[date_to]" value="<?=$v($f, 'date_to')?>"></div>
                <?php echo $input('f[reference_book]', 'ማጣቀሻ መጽሐፍ', isset($f['reference_book']) ? $f['reference_book'] : '', 'col-md-6'); ?>
            <?php else: ?>
                <?php echo $input('f[week]', 'Week', isset($f['week']) ? $f['week'] : ''); ?>
                <?php echo $input('f[date_day]', 'Date and day', isset($f['date_day']) ? $f['date_day'] : ''); ?>
                <?php echo $input('f[unit_topics]', 'Unit and topics', isset($f['unit_topics']) ? $f['unit_topics'] : '', 'col-md-6'); ?>
                <?php echo $input('f[helps_learner]', "The lesson helps learner's", isset($f['helps_learner']) ? $f['helps_learner'] : '', 'col-md-6'); ?>
                <div class="col-md-12"><label class="control-label">Competency: at the end of this lesson the children will be able to:</label></div>
                <?php for ($k = 0; $k < 3; $k++): ?>
                <?php echo $input('f[comp][' . $k . ']', ($k + 1) . '.', isset($f['comp'][$k]) ? $f['comp'][$k] : '', 'col-md-4'); ?>
                <?php endfor; ?>
            <?php endif; ?>
        </div>
        <hr>
        <div id="lpRows">
            <?php foreach ($rows as $i => $r) { echo $rowHtml($i, $r); } ?>
        </div>
        <button type="button" class="btn btn-default mb-md" id="lpAdd"><i class="fas fa-plus"></i> Add another lesson</button>
        <hr>
        <div class="row">
            <?php if ($am): ?>
                <?php echo $input('f[special_support]', 'ልዩ ፍላጎት ላላቸው ተማሪዎች የሚደረግ ድጋፍ', isset($f['special_support']) ? $f['special_support'] : '', 'col-md-12'); ?>
                <?php echo $input('f[support_low]', 'በትምህርት አቀባበላቸው - ዝቅ ባለ ደረጃ ላሉ', isset($f['support_low']) ? $f['support_low'] : '', 'col-md-12'); ?>
                <?php echo $input('f[support_mid]', 'በመካከለኛ ደረጃ ላሉ', isset($f['support_mid']) ? $f['support_mid'] : '', 'col-md-12'); ?>
                <?php echo $input('f[support_high]', 'ላቅ ባለ ደረጃ ላሉ', isset($f['support_high']) ? $f['support_high'] : '', 'col-md-12'); ?>
                <?php echo $input('f[sign_teacher_name]', 'የመምህር ስም', isset($f['sign_teacher_name']) ? $f['sign_teacher_name'] : '', 'col-md-4'); ?>
                <?php echo $input('f[sign_teacher_date]', 'ቀን', isset($f['sign_teacher_date']) ? $f['sign_teacher_date'] : '', 'col-md-4'); ?>
                <?php echo $input('f[sign_teacher]', 'ፊርማ', isset($f['sign_teacher']) ? $f['sign_teacher'] : '', 'col-md-4'); ?>
                <?php echo $input('f[sign_vp_name]', 'ም/ር/መምህር ስም', isset($f['sign_vp_name']) ? $f['sign_vp_name'] : '', 'col-md-4'); ?>
                <?php echo $input('f[sign_vp_date]', 'ቀን', isset($f['sign_vp_date']) ? $f['sign_vp_date'] : '', 'col-md-4'); ?>
                <?php echo $input('f[sign_vp]', 'ፊርማ', isset($f['sign_vp']) ? $f['sign_vp'] : '', 'col-md-4'); ?>
                <?php echo $input('f[comment]', 'አስተያየት', isset($f['comment']) ? $f['comment'] : '', 'col-md-12'); ?>
                <?php echo $input('f[self_eval]', 'መምህራን ካስተማሩ በኋላ ራሳቸውን የሚመዝኑበት', isset($f['self_eval']) ? $f['self_eval'] : '', 'col-md-12'); ?>
            <?php else: ?>
                <?php echo $input('f[special_support]', 'Support learners of special need students', isset($f['special_support']) ? $f['special_support'] : '', 'col-md-12'); ?>
                <?php echo $input('f[slow]', 'Slow learners', isset($f['slow']) ? $f['slow'] : '', 'col-md-12'); ?>
                <?php echo $input('f[medium]', 'Medium learners', isset($f['medium']) ? $f['medium'] : '', 'col-md-12'); ?>
                <?php echo $input('f[fast]', 'Fast learners', isset($f['fast']) ? $f['fast'] : '', 'col-md-12'); ?>
                <?php echo $input('f[sign_teacher_name]', "Teacher's name", isset($f['sign_teacher_name']) ? $f['sign_teacher_name'] : '', 'col-md-4'); ?>
                <?php echo $input('f[sign_teacher]', 'Sign', isset($f['sign_teacher']) ? $f['sign_teacher'] : '', 'col-md-4'); ?>
                <?php echo $input('f[sign_teacher_date]', 'Date', isset($f['sign_teacher_date']) ? $f['sign_teacher_date'] : '', 'col-md-4'); ?>
                <?php echo $input('f[sign_vp_name]', 'V/principal', isset($f['sign_vp_name']) ? $f['sign_vp_name'] : '', 'col-md-4'); ?>
                <?php echo $input('f[sign_vp]', 'Sign', isset($f['sign_vp']) ? $f['sign_vp'] : '', 'col-md-4'); ?>
                <?php echo $input('f[sign_vp_date]', 'Date', isset($f['sign_vp_date']) ? $f['sign_vp_date'] : '', 'col-md-4'); ?>
                <?php echo $input('f[comment]', 'Comment', isset($f['comment']) ? $f['comment'] : '', 'col-md-12'); ?>
            <?php endif; ?>
        </div>
    </div>
    <footer class="panel-footer">
        <a href="<?=base_url('lesson_plan?week=' . $plan['week_start'])?>" class="btn btn-default">Back</a>
        <div class="pull-right">
            <button type="submit" name="action" value="draft" class="btn btn-default"><i class="fas fa-save"></i> Save draft</button>
            <button type="submit" name="action" value="submit" class="btn btn-primary" onclick="return confirm('Submit this lesson plan to the admin for review?');"><i class="fas fa-paper-plane"></i> Submit for review</button>
        </div>
    </footer>
    <?php echo form_close(); ?>
</section>
</div></div>
<script type="text/template" id="lpTemplate"><?php echo $rowHtml('__I__', array()); ?></script>
<script>
$(function () {
    var next = <?=count($rows)?>;
    function renumber() { $('#lpRows .lp-row').each(function (i) { $(this).find('.lp-num').text(i + 1); }); }
    $('#lpAdd').on('click', function () {
        var html = $('#lpTemplate').html().replace(/__I__/g, next++);
        $('#lpRows').append(html);
        renumber();
    });
    $('#lpRows').on('click', '.lp-remove', function () {
        if ($('#lpRows .lp-row').length > 1) { $(this).closest('.lp-row').remove(); renumber(); }
    });
    renumber();
});
</script>
