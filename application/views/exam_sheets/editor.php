<div class="row"><div class="col-md-12">
<section class="panel">
<header class="panel-heading"><h4 class="panel-title"><i class="fas fa-pen"></i> Edit <?=html_escape($doc_info['title'])?> before download</h4></header>
<?php echo form_open('exam_sheets/export', array('id' => 'exportForm')); ?>
<input type="hidden" name="doc" value="<?=$doc?>">
<input type="hidden" name="payload" id="payload" value="">
<input type="hidden" name="use_design" id="use_design" value="0">
<div class="panel-body">
    <p class="text-muted">Change any title, name, mark or label, remove or add students, then download. Ranks are recalculated by Excel from the averages. Nothing here changes the school's saved marks.</p>
    <div id="edDetails" class="row"></div>
    <hr>
    <h5><strong>Students</strong></h5>
    <div class="table-responsive"><table class="table table-bordered table-condensed" id="edStudents"></table></div>
    <button type="button" class="btn btn-default btn-sm" id="edAddStudent"><i class="fas fa-plus"></i> Add student</button>
    <div id="edExtra" class="mt-lg"></div>
</div>
<footer class="panel-footer text-right">
    <a href="<?=base_url('exam_sheets/' . $doc)?>" class="btn btn-default">Back</a>
    <button type="submit" class="btn btn-default" onclick="$('#use_design').val('0');"><i class="fas fa-file-excel"></i> Download Excel</button>
    <?php if (!empty($has_design)): ?><button type="submit" class="btn btn-primary" onclick="$('#use_design').val('1');"><i class="fas fa-file-download"></i> Download with my design</button><?php endif; ?>
</footer>
<?php echo form_close(); ?>
</section>
</div></div>
<script type="application/json" id="edModel"><?=$model_json?></script>
<script>
$(function () {
    var M = JSON.parse($('#edModel').text());
    var doc = M.doc, selSub = 0, selStu = 0;

    function esc(s) { return String(s === null || s === undefined ? '' : s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;'); }
    function num(v) { v = String(v).trim(); if (v === '') return null; var n = parseFloat(v); return isNaN(n) ? null : n; }
    function inp(cls, val, extra) { return '<input class="form-control input-sm ' + cls + '" value="' + esc(val) + '" ' + (extra || '') + '>'; }

    function details() {
        var h = '';
        var f = [['year', 'Academic year'], ['year_short', 'Title year (e.g. 2025/26)'], ['class_name', 'Class'], ['section_name', 'Section']];
        f.forEach(function (x) { h += '<div class="col-md-3 form-group"><label>' + x[1] + '</label>' + inp('ed-d', M[x[0]], 'data-k="' + x[0] + '"') + '</div>'; });
        if (doc === 'rank_list') M.tables.forEach(function (t, i) {
            h += '<div class="col-md-3 form-group"><label>Table ' + (i + 1) + ' heading</label>' + inp('ed-tt', t.title, 'data-i="' + i + '"') + '</div>';
        });
        if (doc === 'transfer_sheet') M.terms.forEach(function (t, i) {
            h += '<div class="col-md-3 form-group"><label>Term column ' + (i + 1) + '</label>' + inp('ed-term', t, 'data-i="' + i + '"') + '</div>';
        });
        if (doc === 'report_card') M.col_headers.forEach(function (t, i) {
            h += '<div class="col-md-2 form-group"><label>Column ' + (i + 1) + '</label>' + inp('ed-ch', t, 'data-i="' + i + '"') + '</div>';
        });
        $('#edDetails').html(h);
    }

    function students() {
        var head = '<tr><th>#</th><th>Name</th><th style="width:70px">Gender</th><th style="width:70px">Age</th>';
        if (doc === 'rank_list') M.tables.forEach(function (t, i) { head += '<th style="width:110px">Average ' + (i + 1) + '</th>'; });
        head += '<th style="width:50px"></th></tr>';
        var h = head;
        M.students.forEach(function (s, i) {
            h += '<tr><td>' + (i + 1) + '</td><td>' + inp('ed-sn', s.name, 'data-i="' + i + '"') + '</td><td>' + inp('ed-sg', s.gender, 'data-i="' + i + '" maxlength="1"') + '</td><td>' + inp('ed-sa', s.age, 'data-i="' + i + '"') + '</td>';
            if (doc === 'rank_list') M.tables.forEach(function (t, k) { h += '<td>' + inp('ed-av', t.avg[i], 'data-i="' + i + '" data-k="' + k + '"') + '</td>'; });
            h += '<td><button type="button" class="btn btn-danger btn-xs ed-del" data-i="' + i + '"><i class="fas fa-times"></i></button></td></tr>';
        });
        $('#edStudents').html(h);
    }

    function extra() {
        var h = '';
        if (doc === 'transfer_sheet') {
            h += '<h5><strong>Marks</strong> &nbsp; Subject: <select id="edSub" class="form-control input-sm" style="display:inline-block;width:auto">';
            M.subjects.forEach(function (s, i) { h += '<option value="' + i + '"' + (i == selSub ? ' selected' : '') + '>' + esc(s) + '</option>'; });
            h += '</select> &nbsp; Rename: ' + inp('ed-subname', M.subjects[selSub], 'style="display:inline-block;width:240px"') + '</h5>';
            h += '<div class="table-responsive"><table class="table table-bordered table-condensed"><tr><th>Student</th>';
            M.terms.forEach(function (t) { h += '<th>' + esc(t) + '</th>'; });
            h += '</tr>';
            M.students.forEach(function (s, i) {
                h += '<tr><td>' + esc(s.name) + '</td>';
                for (var j = 0; j < 4; j++) h += '<td style="width:110px">' + inp('ed-sc', M.scores[i][selSub][j], 'data-i="' + i + '" data-j="' + j + '"') + '</td>';
                h += '</tr>';
            });
            h += '</table></div>';
        }
        if (doc === 'report_card') {
            h += '<h5><strong>Card</strong> &nbsp; Student: <select id="edStu" class="form-control input-sm" style="display:inline-block;width:auto">';
            M.students.forEach(function (s, i) { h += '<option value="' + i + '"' + (i == selStu ? ' selected' : '') + '>' + esc(s.name) + '</option>'; });
            h += '</select></h5>';
            h += '<div class="table-responsive"><table class="table table-bordered table-condensed"><tr><th>Subject</th>';
            M.col_headers.forEach(function (c) { h += '<th>' + esc(c) + '</th>'; });
            h += '</tr>';
            M.subjects.forEach(function (sub, k) {
                h += '<tr><td>' + inp('ed-cs', sub, 'data-k="' + k + '"') + '</td>';
                for (var c = 0; c < 6; c++) h += '<td style="width:100px">' + inp('ed-cv', M.card[selStu].cols[c][k], 'data-c="' + c + '" data-k="' + k + '"') + '</td>';
                h += '</tr>';
            });
            h += '<tr><td><strong>Rank</strong></td>';
            for (var c = 0; c < 6; c++) h += '<td>' + inp('ed-cr', M.card[selStu].rank[c], 'data-c="' + c + '"') + '</td>';
            h += '</tr></table></div>';
        }
        $('#edExtra').html(h);
    }

    function all() { details(); students(); extra(); }
    all();

    $(document).on('input', '.ed-d', function () { M[$(this).data('k')] = $(this).val(); });
    $(document).on('input', '.ed-tt', function () { M.tables[$(this).data('i')].title = $(this).val(); });
    $(document).on('input', '.ed-term', function () { M.terms[$(this).data('i')] = $(this).val(); });
    $(document).on('input', '.ed-ch', function () { M.col_headers[$(this).data('i')] = $(this).val(); });
    $(document).on('input', '.ed-sn', function () { M.students[$(this).data('i')].name = $(this).val(); });
    $(document).on('input', '.ed-sg', function () { M.students[$(this).data('i')].gender = $(this).val(); });
    $(document).on('input', '.ed-sa', function () { M.students[$(this).data('i')].age = $(this).val(); });
    $(document).on('input', '.ed-av', function () { M.tables[$(this).data('k')].avg[$(this).data('i')] = num($(this).val()); });
    $(document).on('input', '.ed-sc', function () { M.scores[$(this).data('i')][selSub][$(this).data('j')] = num($(this).val()); });
    $(document).on('input', '.ed-subname', function () { M.subjects[selSub] = $(this).val(); });
    $(document).on('change', '#edSub', function () { selSub = parseInt($(this).val(), 10); extra(); });
    $(document).on('change', '#edStu', function () { selStu = parseInt($(this).val(), 10); extra(); });
    $(document).on('input', '.ed-cs', function () { M.subjects[$(this).data('k')] = $(this).val(); });
    $(document).on('input', '.ed-cv', function () { M.card[selStu].cols[$(this).data('c')][$(this).data('k')] = num($(this).val()); });
    $(document).on('input', '.ed-cr', function () { M.card[selStu].rank[$(this).data('c')] = num($(this).val()); });

    $(document).on('click', '.ed-del', function () {
        if (M.students.length <= 1) return;
        var i = $(this).data('i');
        M.students.splice(i, 1);
        if (M.tables) M.tables.forEach(function (t) { t.avg.splice(i, 1); });
        if (M.scores) M.scores.splice(i, 1);
        if (M.card) M.card.splice(i, 1);
        if (selStu >= M.students.length) selStu = 0;
        all();
    });
    $('#edAddStudent').on('click', function () {
        M.students.push({name: '', gender: '', age: ''});
        if (M.tables) M.tables.forEach(function (t) { t.avg.push(null); });
        if (M.scores) { var r = []; M.subjects.forEach(function () { r.push([null, null, null, null]); }); M.scores.push(r); }
        if (M.card) { var cols = []; for (var c = 0; c < 6; c++) { var col = []; M.subjects.forEach(function () { col.push(null); }); cols.push(col); } M.card.push({cols: cols, rank: [null, null, null, null, null, null]}); }
        all();
    });
    $('#exportForm').on('submit', function () { $('#payload').val(JSON.stringify(M)); });
});
</script>
