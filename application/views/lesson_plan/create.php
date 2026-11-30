<?php $e = function ($v) { return html_escape((string)$v); }; ?>
<div class="row"><div class="col-md-6 col-md-offset-3">
<section class="panel">
    <header class="panel-heading"><h4 class="panel-title"><i class="fas fa-plus"></i> New Weekly Lesson Plan</h4></header>
    <?php echo form_open('lesson_plan/create'); ?>
    <div class="panel-body">
        <div class="form-group">
            <label class="control-label">Week (pick any date in that week) <span class="required">*</span></label>
            <input type="date" name="week" class="form-control" required value="<?=$e($week)?>">
        </div>
        <div class="form-group">
            <label class="control-label">Class - Section - Subject <span class="required">*</span></label>
            <select name="option" class="form-control" required>
                <option value="">Select</option>
                <?php foreach ($options as $k => $o): ?><option value="<?=$e($k)?>"><?=$e($o['label'])?></option><?php endforeach; ?>
            </select>
            <?php if (empty($options)): ?><small class="text-danger">You have no assigned classes / subjects yet. Ask the admin to assign you in Subject Assign or the class schedule.</small><?php endif; ?>
        </div>
        <div class="form-group">
            <label class="control-label">Form language <span class="required">*</span></label><br>
            <label class="radio-inline"><input type="radio" name="lang" value="en" checked> English</label>
            <label class="radio-inline"><input type="radio" name="lang" value="am"> አማርኛ (Amharic)</label>
        </div>
    </div>
    <footer class="panel-footer text-right">
        <a class="btn btn-default" href="<?=base_url('lesson_plan')?>">Cancel</a>
        <button class="btn btn-primary"><i class="fas fa-arrow-right"></i> Continue</button>
    </footer>
    <?php echo form_close(); ?>
</section>
</div></div>
