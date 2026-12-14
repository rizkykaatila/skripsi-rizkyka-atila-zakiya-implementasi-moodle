<?php
defined('MOODLE_INTERNAL') || die();

class block_broneperiode extends block_base {
    public function init() {
        $this->title = get_string('pluginname', 'block_broneperiode');
    }

    public function applicable_formats() {
        return ['my' => true];
    }

    public function hide_header() {
        return true;
    }

    public function get_content() {
        global $OUTPUT, $PAGE, $USER;
        if ($this->content !== null) {
            return $this->content;
        }

        $handler = \core_course\customfield\course_handler::create();
        $favourites = \core_favourites\service_factory::get_service_for_user_context(
            context_user::instance($USER->id)
        );
        $groups = [];
        $courses = enrol_get_my_courses(['idnumber', 'enablecompletion'], 'c.id ASC');
        $demoduplicateids = [];
        $preferredbyname = [];
        foreach ($courses as $candidate) {
            $namekey = core_text::strtolower(trim(preg_replace('/\s+/', ' ', strip_tags($candidate->fullname))));
            $existing = $preferredbyname[$namekey] ?? null;
            if ($existing === null) {
                $preferredbyname[$namekey] = $candidate;
                continue;
            }
            $existingisdemo = preg_match('/^BRONE-DEMO-/i', (string)($existing->idnumber ?: $existing->shortname));
            $candidateisdemo = preg_match('/^BRONE-DEMO-/i', (string)($candidate->idnumber ?: $candidate->shortname));
            if ($existingisdemo && !$candidateisdemo) {
                $demoduplicateids[$existing->id] = true;
                $preferredbyname[$namekey] = $candidate;
            } else if (!$existingisdemo && $candidateisdemo) {
                $demoduplicateids[$candidate->id] = true;
            }
        }
        foreach ($courses as $course) {
            if (isset($demoduplicateids[$course->id])) {
                continue;
            }
            $context = context_course::instance($course->id);
            $fields = $handler->export_instance_data_object($course->id);
            $key = trim((string)($fields->periode_brone ?? ''));
            if (preg_match('/^(\d{4})-([12])$/D', $key, $parts)) {
                $term = $parts[2] === '1' ? 'Ganjil' : 'Genap';
                $period = $term . ' ' . $parts[1] . '/' . ((int)$parts[1] + 1);
            } else {
                $key = '0000-0';
                $period = 'Periode belum diatur';
            }
            $progress = \core_completion\progress::get_course_progress_percentage($course, $USER->id);
            $sks = trim((string)($fields->sks_brone ?? ''));
            $groups[$key]['period'] = $period;
            $groups[$key]['courses'][] = [
                'id' => (int)$course->id,
                'url' => (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
                'name' => html_entity_decode(strip_tags(format_string($course->fullname, true, ['context' => $context])),
                    ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'code' => $course->idnumber ?: $course->shortname,
                'sks' => preg_match('/^\d+$/D', $sks) && (int)$sks > 0 ? $sks : '',
                'faculty' => $fields->fakultas_brone ?? '',
                'program' => $fields->prodi_brone ?? '',
                'degree' => $fields->jenjang_brone ?? '',
                'progress' => $progress === null ? null : (int)round($progress),
                'star' => $favourites->favourite_exists('core_course', 'courses', $course->id, $context),
                'hidden' => (bool)get_user_preferences('block_myoverview_hidden_course_' . $course->id, 0),
            ];
        }
        krsort($groups);
        $options = [
            'groups' => array_values($groups),
            'endpoint' => (new moodle_url('/blocks/broneperiode/action.php'))->out(false),
            'icons' => (new moodle_url('/blocks/broneperiode/pix/'))->out(false),
            'sesskey' => sesskey(),
        ];
        $PAGE->requires->css(new moodle_url('/blocks/broneperiode/styles.css', ['v' => 5]));
        $PAGE->requires->js(new moodle_url('/blocks/broneperiode/dashboard.js', ['v' => 5]));
        $this->content = (object)[
            'text' => $OUTPUT->render_from_template('block_broneperiode/dashboard', [
                'data' => json_encode($options, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
            ]),
            'footer' => '',
        ];
        return $this->content;
    }
}
