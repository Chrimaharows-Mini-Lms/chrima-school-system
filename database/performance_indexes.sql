-- Optional: the application creates these automatically the first time the Gradebook is opened.
-- Run manually (e.g. in phpMyAdmin, off-peak) if you prefer. Skip any line that says the key already exists.
ALTER TABLE `mark` ADD INDEX `idx_mark_lookup` (`exam_id`,`class_id`,`section_id`,`subject_id`,`session_id`);
ALTER TABLE `mark` ADD INDEX `idx_mark_student` (`student_id`,`exam_id`);
ALTER TABLE `timetable_exam` ADD INDEX `idx_te_lookup` (`exam_id`,`class_id`,`section_id`,`subject_id`);
ALTER TABLE `timetable_exam` ADD INDEX `idx_te_class` (`branch_id`,`session_id`,`class_id`,`section_id`);
ALTER TABLE `enroll` ADD INDEX `idx_enroll_class` (`branch_id`,`session_id`,`class_id`,`section_id`);
ALTER TABLE `enroll` ADD INDEX `idx_enroll_student` (`student_id`);
ALTER TABLE `subject_assign` ADD INDEX `idx_sa_class` (`branch_id`,`session_id`,`class_id`,`section_id`);
ALTER TABLE `subject_assign` ADD INDEX `idx_sa_teacher` (`teacher_id`);
ALTER TABLE `timetable_class` ADD INDEX `idx_tc_teacher` (`teacher_id`,`session_id`);
ALTER TABLE `timetable_class` ADD INDEX `idx_tc_class` (`class_id`,`section_id`,`session_id`);
