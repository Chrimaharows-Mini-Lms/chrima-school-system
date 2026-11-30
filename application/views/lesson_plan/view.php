<?php $e = function ($v) { return html_escape((string)$v); }; ?>
<div class="row"><div class="col-md-12">
<section class="panel">
    <header class="panel-heading">
        <h4 class="panel-title"><i class="fas fa-book-open"></i>
            <?=$e(get_type_name_by_id('class', $plan['class_id']) . ' ' . get_type_name_by_id('section', $plan['section_id']) . ' - ' . get_type_name_by_id('subject', $plan['subject_id']))?>
            &mdash; week of <?=$e($plan['week_start'])?>
            <span class="label label-<?=$this->lesson_plan_model->statusClass($plan['status'])?> ml-sm"><?=$e($this->lesson_plan_model->statusLabel($plan['status']))?></span></h4>
    </header>
    <div class="panel-body">
        <p>Teacher: <strong><?=$e($plan['teacher_name'])?></strong>
            <span class="pull-right">
                <a class="btn btn-default btn-sm" target="_blank" href="<?=base_url('lesson_plan/print_doc/' . $plan['id'] . '/print')?>"><i class="fas fa-print"></i> Print / Save as PDF</a>
                <a class="btn btn-default btn-sm" href="<?=base_url('lesson_plan/print_doc/' . $plan['id'] . '/doc')?>"><i class="fas fa-file-word"></i> Download Word</a>
                <?php if ($can_edit): ?><a class="btn btn-primary btn-sm" href="<?=base_url('lesson_plan/edit/' . $plan['id'])?>"><i class="fas fa-edit"></i> Edit</a><?php endif; ?>
            </span></p>
        <?php if (!empty($plan['admin_comment'])): ?>
        <div class="alert alert-<?=($plan['status'] === 'approved') ? 'success' : 'warning'?>"><strong>Admin comment:</strong><br><?=nl2br($e($plan['admin_comment']))?></div>
        <?php endif; ?>

        <?php if ($can_track): ?>
        <?php echo form_open('lesson_plan/progress'); ?>
        <input type="hidden" name="id" value="<?=$plan['id']?>">
        <h5>Progress - tick the lessons you have taught</h5>
        <div class="table-responsive"><table class="table table-bordered">
            <thead><tr><th style="width:60px">Done</th><th>Lesson</th><th>Note</th></tr></thead>
            <tbody>
            <?php foreach ((isset($plan['form']['rows']) ? $plan['form']['rows'] : array()) as $i => $r):
                $title = isset($r['topics']) ? $r['topics'] : (isset($r['main_topic']) ? $r['main_topic'] : '');
                $day = isset($r['date']) ? $r['date'] : (isset($r['date_page']) ? $r['date_page'] : '');
                $p = isset($plan['prog'][$i]) ? $plan['prog'][$i] : array(); ?>
            <tr>
                <td class="text-center"><input type="checkbox" name="done[<?=$i?>]" value="1" <?=!empty($p['done']) ? 'checked' : ''?>></td>
                <td><strong><?=$e($day)?></strong> <?=$e($title)?></td>
                <td><input type="text" class="form-control input-sm" name="note[<?=$i?>]" value="<?=$e(isset($p['note']) ? $p['note'] : '')?>" placeholder="optional note"></td>
            </tr>
            <?php endforeach; ?>
            </tbody></table></div>
        <button class="btn btn-default"><i class="fas fa-check"></i> Save progress</button>
        <hr>
        <?php echo form_close(); ?>
        <?php endif; ?>

        <?php $this->load->view('lesson_plan/document', array('plan' => $plan, 'groups' => $groups, 'school' => $school, 'year' => $year)); ?>
    </div>

    <?php if ($can_review): ?>
    <?php echo form_open('lesson_plan/review'); ?>
    <input type="hidden" name="id" value="<?=$plan['id']?>">
    <footer class="panel-footer">
        <div class="form-group">
            <label class="control-label">Review comment (required when returning to the teacher)</label>
            <textarea name="comment" class="form-control" rows="3"></textarea>
        </div>
        <div class="text-right">
            <button name="decision" value="return" class="btn btn-warning"><i class="fas fa-undo"></i> Return to teacher</button>
            <button name="decision" value="approve" class="btn btn-success"><i class="fas fa-check"></i> Approve</button>
        </div>
    </footer>
    <?php echo form_close(); ?>
    <?php endif; ?>
</section>
</div></div>
