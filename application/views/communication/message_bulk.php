<div class="panel">
    <div class="panel-heading"><h4 class="panel-title"><i class="fas fa-bullhorn"></i> Bulk Message to Parents</h4></div>
    <?php echo form_open('communication/bulk_send', array('class' => 'frm-submit-data', 'id' => 'bulkMessageForm')); ?>
    <div class="panel-body">
        <p class="text-muted">The message is delivered separately to the inbox of every parent whose child is in the selected class and section (greetings, general notifications, etc.).</p>
        <?php if (is_superadmin_loggedin()): ?>
        <div class="form-group">
            <label class="control-label"><?=translate('branch')?> <span class="required">*</span></label>
            <?php echo form_dropdown('branch_id', $this->app_lib->getSelectList('branch'), '', "class='form-control' id='bulkBranch' data-plugin-selectTwo data-width='100%'"); ?>
            <span class="error"></span>
        </div>
        <?php endif; ?>
        <?php if (!empty($is_teacher_sender)): ?>
        <div class="form-group">
            <label class="control-label"><?=translate('class')?> / <?=translate('section')?> <span class="required">*</span></label>
            <?php
            $arr = array('' => translate('select'));
            foreach ($teacher_class_sections as $item) {
                $arr[$item['class_id'] . ':' . $item['section_id']] = get_type_name_by_id('class', $item['class_id']) . ' - ' . get_type_name_by_id('section', $item['section_id']);
            }
            echo form_dropdown('class_section', $arr, '', "class='form-control' data-plugin-selectTwo data-width='100%'");
            ?>
            <span class="error"></span>
        </div>
        <?php else: ?>
        <div class="row">
            <div class="col-md-6 form-group">
                <label class="control-label"><?=translate('class')?> <span class="required">*</span></label>
                <?php echo form_dropdown('class_id', $this->app_lib->getClass($branch_id), '', "class='form-control' id='bulkClass' data-plugin-selectTwo data-width='100%'"); ?>
                <span class="error"></span>
            </div>
            <div class="col-md-6 form-group">
                <label class="control-label"><?=translate('section')?> <span class="required">*</span></label>
                <?php echo form_dropdown('section_id', array('' => translate('select_class_first')), '', "class='form-control' id='bulkSection' data-plugin-selectTwo data-width='100%'"); ?>
                <span class="error"></span>
            </div>
        </div>
        <?php endif; ?>
        <div class="form-group">
            <label class="control-label"><?=translate('subject')?> <span class="required">*</span></label>
            <input name="subject" type="text" class="form-control">
            <span class="error"></span>
        </div>
        <div class="form-group">
            <label class="control-label"><?=translate('message')?> <span class="required">*</span></label>
            <textarea name="message_body" class="form-control summernote" rows="8"></textarea>
            <span class="error"></span>
        </div>
    </div>
    <div class="panel-footer text-right">
        <button type="submit" class="btn btn-default" data-loading-text="<i class='fas fa-spinner fa-spin'></i> Processing"><i class="fas fa-paper-plane"></i> Send to all parents</button>
    </div>
    <?php echo form_close(); ?>
</div>
<script>
$(function () {
    $('#bulkBranch').on('change', function () {
        $.post(base_url + 'ajax/getClassByBranch', {branch_id: $(this).val()}, function (d) {
            $('#bulkClass').html(d).trigger('change.select2');
            $('#bulkSection').html('<option value="">Select Class First</option>').trigger('change.select2');
        });
    });
    $('#bulkClass').on('change', function () {
        var c = $(this).val();
        if (!c) { $('#bulkSection').html('<option value="">Select Class First</option>').trigger('change.select2'); return; }
        $.post(base_url + 'ajax/getSectionByClass', {class_id: c, all: 0, multi: 0}, function (d) {
            $('#bulkSection').html(d).trigger('change.select2');
        });
    });
});
</script>
