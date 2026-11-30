<?php $isRank = ($doc === 'rank_list'); ?>
<div class="row">
<div class="col-md-12"><section class="panel">
<header class="panel-heading"><h4 class="panel-title"><i class="<?=$doc_info['icon']?>"></i> <?=html_escape($doc_info['title'])?> (Excel)</h4></header>
<?php echo form_open('exam_sheets/' . $doc, array('class' => 'validate')); ?>
<div class="panel-body"><div class="row">
<?php if (is_superadmin_loggedin()): ?>
<div class="col-md-3 mb-sm"><label class="control-label">Branch <span class="required">*</span></label>
<?php echo form_dropdown('branch_id', $this->app_lib->getSelectList('branch'), $branch_id, "class='form-control' id='sheet_branch_id' data-plugin-selectTwo data-width='100%'"); ?></div>
<?php endif; ?>
<div class="col-md-3 mb-sm"><label class="control-label">Class <span class="required">*</span></label>
<?php echo form_dropdown('class_id', $this->app_lib->getClass($branch_id), set_value('class_id'), "class='form-control' id='sheet_class_id' required data-plugin-selectTwo data-width='100%'"); ?></div>
<div class="col-md-3 mb-sm"><label class="control-label">Section <span class="required">*</span></label>
<?php echo form_dropdown('section_id', $this->app_lib->getSections(set_value('class_id')), set_value('section_id'), "class='form-control' id='sheet_section_id' required data-plugin-selectTwo data-width='100%'"); ?></div>
<?php if ($isRank): ?>
<div class="col-md-3 mb-sm"><label class="control-label">Left table <span class="required">*</span></label>
<select name="term_a" class="form-control" required data-plugin-selectTwo data-width="100%">
<?php foreach ($terms as $t): ?><option value="<?=$t['id']?>"><?=html_escape($t['name'])?></option><?php endforeach; ?>
<option value="yearly">Yearly average</option></select></div>
<div class="col-md-3 mb-sm"><label class="control-label">Right table</label>
<select name="term_b" class="form-control" data-plugin-selectTwo data-width="100%">
<option value="">None (single table)</option>
<?php foreach ($terms as $t): ?><option value="<?=$t['id']?>"><?=html_escape($t['name'])?></option><?php endforeach; ?>
<option value="yearly">Yearly average</option></select></div>
<?php endif; ?>
</div>
<?php if (empty($terms) && $doc !== 'name_list'): ?>
<div class="alert alert-warning mt-md mb-none">No academic terms are defined yet. Add them in Marks &gt; Academic Terms / Semesters.</div>
<?php endif; ?>
</div>
<footer class="panel-footer text-right">
<button type="submit" name="mode" value="edit" class="btn btn-default"><i class="fas fa-pen"></i> Preview &amp; Edit</button>
<button type="submit" name="mode" value="download" class="btn btn-default"><i class="fas fa-file-excel"></i> Download Excel</button>
<?php if (!empty($has_design)): ?><button type="submit" name="mode" value="design" class="btn btn-primary"><i class="fas fa-file-download"></i> Download with my design</button><?php endif; ?>
</footer>
<?php echo form_close(); ?>
</section>
<?php if (!empty($can_manage_design)): ?>
<section class="panel">
<header class="panel-heading"><h4 class="panel-title"><i class="fas fa-palette"></i> My own design (optional)</h4></header>
<div class="panel-body">
<p>Upload your own Excel (.xlsx) layout. Type placeholders such as <code>{{name}}</code> in the cells; the system keeps all your fonts, colours, borders and images and fills in the data.
<?php $tok = array('name_list' => '<code>{{no}} {{name}} {{gender}} {{age}}</code> in ONE row (it is repeated for every student). Anywhere else: <code>{{class}} {{section}} {{year}} {{count}}</code>.', 'rank_list' => 'Repeating row: <code>{{no}} {{name}} {{average}} {{rank}}</code> (second table: <code>{{average2}} {{rank2}}</code>). Anywhere else: <code>{{class}} {{section}} {{year}} {{term}} {{term2}}</code>.', 'transfer_sheet' => 'One sheet is created per subject. Repeating row: <code>{{no}} {{name}} {{term1}} {{term2}} {{term3}} {{term4}} {{yearly}}</code>. Anywhere else: <code>{{subject}} {{class}} {{section}} {{year}} {{term1_name}} ... {{term4_name}}</code>.', 'report_card' => 'One sheet is created per student. Repeating row (one per subject): <code>{{subject}} {{q1}} {{q2}} {{sem1}} {{q3}} {{q4}} {{yearly}}</code>. Anywhere else: <code>{{name}} {{class}} {{section}} {{year}} {{age}} {{gender}}</code>, headers <code>{{h_q1}} {{h_q2}} {{h_sem1}} {{h_q3}} {{h_q4}} {{h_yearly}}</code>, and <code>{{total_q1}} {{average_q1}} {{rank_q1}}</code> (same for q2, sem1, q3, q4, yearly).'); echo $tok[$doc]; ?>
Download a <a href="<?=base_url('assets/sheet_design_samples/' . $doc . '.xlsx')?>">sample design</a> to start from.</p>
<?php echo form_open_multipart('exam_sheets/upload_design', array('class' => 'form-inline')); ?>
<input type="hidden" name="doc" value="<?=$doc?>">
<input type="file" name="design" accept=".xlsx" class="form-control" style="display:inline-block" required>
<button class="btn btn-default"><i class="fas fa-upload"></i> Upload design</button>
<?php echo form_close(); ?>
<?php if (!empty($has_design)): ?>
<?php echo form_open('exam_sheets/remove_design', array('class' => 'mt-sm')); ?>
<input type="hidden" name="doc" value="<?=$doc?>">
<span class="text-success"><i class="fas fa-check"></i> A custom design is saved and in use for "Download with my design".</span>
<button class="btn btn-danger btn-xs" onclick="return confirm('Remove the saved design?');">Remove</button>
<?php echo form_close(); ?>
<?php endif; ?>
</div></section>
<?php endif; ?>
</div></div>
<script>
$(function(){
    $('#sheet_branch_id').on('change', function(){
        $.ajax({url: base_url + 'ajax/getClassByBranch', type: 'POST', data: {branch_id: $(this).val()}, success: function(data){
            $('#sheet_class_id').html(data).trigger('change.select2');
            $('#sheet_section_id').html('<option value="">Select Class First</option>').trigger('change.select2');
        }});
    });
    $('#sheet_class_id').on('change', function(){
        var classID = $(this).val();
        if (!classID) { $('#sheet_section_id').html('<option value="">Select Class First</option>').trigger('change.select2'); return; }
        $.ajax({url: base_url + 'ajax/getSectionByClass', type: 'POST', data: {class_id: classID, all: 0, multi: 0}, success: function(data){
            $('#sheet_section_id').html(data).trigger('change.select2');
        }});
    });
});
</script>
