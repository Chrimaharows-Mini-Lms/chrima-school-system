<?php $e = function ($v) { return html_escape((string)$v); }; ?>
<div class="row"><div class="col-md-12">
<section class="panel">
    <header class="panel-heading"><h4 class="panel-title"><i class="fas fa-book-open"></i> Weekly Lesson Plans</h4></header>
    <?php echo form_open('lesson_plan', array('method' => 'get')); ?>
    <div class="panel-body">
        <div class="row">
            <div class="col-md-3 form-group">
                <label class="control-label">Pick any date in the week</label>
                <input type="date" name="week" class="form-control" value="<?=$e($week)?>">
            </div>
            <?php if (!$is_teacher): ?>
            <div class="col-md-3 form-group">
                <label class="control-label">Status</label>
                <select name="status" class="form-control">
                    <option value="">All</option>
                    <?php foreach (array('submitted' => 'Submitted for review', 'returned' => 'Returned for correction', 'approved' => 'Approved', 'draft' => 'Draft') as $k => $l): ?>
                    <option value="<?=$k?>" <?=($status === $k) ? 'selected' : ''?>><?=$l?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="col-md-3 form-group"><label class="control-label">&nbsp;</label><br>
                <button class="btn btn-default"><i class="fas fa-filter"></i> Show</button>
                <?php if ($is_teacher): ?><a class="btn btn-primary" href="<?=base_url('lesson_plan/create?week=' . urlencode($week))?>"><i class="fas fa-plus"></i> New lesson plan</a><?php endif; ?>
            </div>
        </div>
        <?php if (!empty($week_range)): ?><p class="text-muted mb-none">Week: <?=$e($week_range[0])?> to <?=$e($week_range[1])?></p><?php endif; ?>
    </div>
    <?php echo form_close(); ?>
    <div class="panel-body">
        <div class="table-responsive">
        <table class="table table-bordered table-hover mb-none">
            <thead><tr><th>Week of</th><?php if (!$is_teacher): ?><th>Teacher</th><?php endif; ?><th>Class - Section</th><th>Subject</th><th>Language</th><th>Status</th><th>Updated</th><th></th></tr></thead>
            <tbody>
            <?php if (empty($plans)): ?><tr><td colspan="8" class="text-center text-muted">No lesson plans found.</td></tr><?php endif; ?>
            <?php foreach ($plans as $p): ?>
            <tr>
                <td><?=$e($p['week_start'])?></td>
                <?php if (!$is_teacher): ?><td><?=$e($p['teacher_name'])?></td><?php endif; ?>
                <td><?=$e(get_type_name_by_id('class', $p['class_id']) . ' - ' . get_type_name_by_id('section', $p['section_id']))?></td>
                <td><?=$e(get_type_name_by_id('subject', $p['subject_id']))?></td>
                <td><?=($p['lang'] === 'am') ? 'አማርኛ' : 'English'?></td>
                <td><span class="label label-<?=$this->lesson_plan_model->statusClass($p['status'])?>"><?=$e($this->lesson_plan_model->statusLabel($p['status']))?></span></td>
                <td><?=$e($p['updated_at'] ?: $p['created_at'])?></td>
                <td class="text-right">
                    <a class="btn btn-default btn-xs" href="<?=base_url('lesson_plan/view/' . $p['id'])?>"><i class="fas fa-eye"></i> Open</a>
                    <?php if ($is_teacher && in_array($p['status'], array('draft', 'returned'))): ?>
                    <a class="btn btn-default btn-xs" href="<?=base_url('lesson_plan/edit/' . $p['id'])?>"><i class="fas fa-edit"></i> Edit</a>
                    <?php endif; ?>
                    <?php if ($is_teacher && $p['status'] === 'draft'): ?>
                    <a class="btn btn-danger btn-xs" href="<?=base_url('lesson_plan/delete/' . $p['id'])?>" onclick="return confirm('Delete this draft?');"><i class="fas fa-trash"></i></a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</section>
</div></div>
