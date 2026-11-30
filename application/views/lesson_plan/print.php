<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Lesson Plan</title>
<style>body{margin:18px;font-family:"Times New Roman","Nyala","Abyssinica SIL",serif}
@media print{.noprint{display:none}}
@page{size:A4 landscape;margin:10mm}</style></head>
<body>
<?php if ($mode !== 'doc'): ?>
<div class="noprint" style="margin-bottom:10px"><button onclick="window.print()">Print / Save as PDF</button></div>
<?php endif; ?>
<?php $this->load->view('lesson_plan/document', array('plan' => $plan, 'groups' => $groups, 'school' => $school, 'year' => $year, 'show_progress' => ($plan['status'] === 'approved' && !empty($plan['prog'])))); ?>
<?php if ($mode !== 'doc'): ?><script>window.onload=function(){setTimeout(function(){window.print();},400);};</script><?php endif; ?>
</body></html>
