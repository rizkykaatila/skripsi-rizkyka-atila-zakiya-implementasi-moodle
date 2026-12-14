
<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/lib/enrollib.php');

if ($CFG->wwwroot !== 'http://localhost:8081') {
    throw new coding_exception('This script is for the BRONE local instance only.');
}

$admin = get_admin();
\core\session\manager::set_user($admin);

$handler = \core_course\customfield\course_handler::create();

$categoryname = 'BRONE - Isian Data';
$category = $DB->get_record('course_categories', [
    'idnumber' => 'BRONE-DEMO',
]);

$transaction = $DB->start_delegated_transaction();

try {
    if (!$category) {
        $category = \core_course_category::create([
            'name' => $categoryname,
            'idnumber' => 'BRONE-DEMO',
        ]);
    }
    $category = \core_course_category::get($category->id);
    $category->update((object) ['name' => $categoryname]);

    $fieldcategory = null;

    foreach ($handler->get_categories_with_fields() as $candidate) {
        if ($candidate->get('name') === 'Informasi Course BRONE') {
            $fieldcategory = $candidate;
            break;
        }
    }

    if (!$fieldcategory) {
        $fieldcategory = \core_customfield\category_controller::create(
            $handler->create_category('Informasi Course BRONE')
        );
    }

    $fields = [
        'periode_brone' => 'Periode BRONE (contoh: 2026-1)',
        'sks_brone' => 'SKS',
        'fakultas_brone' => 'Fakultas',
        'prodi_brone' => 'Program Studi',
        'jenjang_brone' => 'Jenjang',
    ];

    $position = 0;

    foreach ($fields as $shortname => $name) {
        if (!$DB->record_exists('customfield_field', [
            'categoryid' => $fieldcategory->get('id'),
            'shortname' => $shortname,
        ])) {
            $field = \core_customfield\field_controller::create(
                0,
                (object) [
                    'type' => 'text',
                    'shortname' => $shortname,
                    'name' => $name,
                    'sortorder' => $position,
                    'configdata' => json_encode([
                        'visibility' => 2,
                        'fieldmaxlength' => 100,
                        'displaysize' => 40,
                    ]),
                ],
                $fieldcategory
            );

            $handler->save_field_configuration($field, (object) []);
        }

        $position++;
    }

    $periods = [
        '2026-1' => [
            'startdate' => strtotime('2026-08-01'),
            'courses' => [
                ['Arsitektur Berbasis Layanan', 4, 'CIF61124'],
                ['Jaringan Nirkabel', 3, 'CIF65217'],
                ['Jaringan Saraf Tiruan', 3, 'CIF65318'],
                ['Komputer Grafis', 2, 'CIF65116'],
                ['Metodologi Penelitian dan Penulisan Ilmiah', 3, 'COM60051'],
                ['Pengembangan Aplikasi Perangkat Bergerak', 3, 'CIF65115'],
                ['Realitas Terkembang', 3, 'CIF61126'],
                ['Statistika Inferensi', 2, 'CIF65319'],
            ],
        ],

        '2025-2' => [
            'startdate' => strtotime('2026-02-01'),
            'courses' => [
                ['Basis Data', 3, 'CIF62104'],
                ['Etika Profesi', 2, 'COM60052'],
                ['Keamanan Informasi', 5, 'CIF64213'],
                ['Kecerdasan Artifisial Lanjut', 5, 'CIF64311'],
                ['Pancasila', 2, 'MPK60008'],
                ['Pengembangan Aplikasi Web', 3, 'CIF64114'],
            ],
        ],

        '2025-1' => [
            'startdate' => strtotime('2025-08-01'),
            'courses' => [
                ['Analisis dan Perancangan Sistem', 5, 'CIF63106'],
                ['Bahasa Indonesia', 2, 'MPK60007'],
                ['Interaksi Manusia dan Komputer', 2, 'CIF63109'],
                ['Jaringan Komputer', 5, 'CIF63207'],
                ['Kecerdasan Artifisial', 2, 'CIF63310'],
                ['Rekayasa Perangkat Lunak', 4, 'CIF61101'],
            ],
        ],

        '2024-2' => [
            'startdate' => strtotime('2025-02-01'),
            'courses' => [
                ['Aljabar Linear', 2, 'CIF62305'],
                ['Algoritma dan Struktur Data', 3, 'COM60004'],
                ['Kewarganegaraan', 2, 'MPK60006'],
                ['Kewirausahaan', 2, 'UBU60003'],
                ['Pemrograman Berorientasi Obyek', 5, 'CIF62003'],
                ['Sistem Operasi', 5, 'CIF62002'],
                ['Statistika dan Teori Peluang', 3, 'CIF62006'],
            ],
        ],

        '2024-1' => [
            'startdate' => strtotime('2024-08-01'),
            'courses' => [
                ['Agama Islam', 2, 'MPK60001'],
                ['Arsitektur dan Organisasi Komputer', 2, 'COM60011'],
                ['Bahasa Inggris', 2, 'UBU60004'],
                ['Kalkulus', 2, 'COM60025'],
                ['Matematika Komputasi', 3, 'COM60015'],
                ['Pemrograman Dasar', 5, 'COM60014'],
                ['Pengantar Keilmuan Komputer', 2, 'COM60016'],
            ],
        ],
    ];

    $manual = enrol_get_plugin('manual');

    if (!$manual) {
        throw new coding_exception(
            'Manual enrolment plugin is not available.'
        );
    }

    $student = $DB->get_field(
        'role',
        'id',
        ['shortname' => 'student'],
        MUST_EXIST
    );

    $number = 0;

    foreach ($periods as $period => $periodData) {
        foreach ($periodData['courses'] as $item) {
            [$name, $sks, $idnumber] = $item;

            $course = $DB->get_record('course', [
                'idnumber' => $idnumber,
            ]);

            if ($course) {
                update_course((object) [
                    'id' => $course->id,
                    'customfield_periode_brone' => $period,
                    'customfield_sks_brone' => $sks === null ? '' : (string) $sks,
                    'customfield_fakultas_brone' => 'Ilmu Komputer',
                    'customfield_prodi_brone' => 'Teknik Informatika',
                    'customfield_jenjang_brone' => 'Sarjana (S1)',
                ]);

                $course = get_course($course->id);

            } else {
                $shortname = 'BRONE-' . $idnumber;

                if ($DB->record_exists('course', [
                    'shortname' => $shortname,
                ])) {
                    throw new coding_exception(
                        'Shortname sudah digunakan: ' . $shortname
                    );
                }

                $course = create_course((object) [
                    'category' => $category->id,
                    'fullname' => $name,
                    'shortname' => $shortname,
                    'idnumber' => $idnumber,
                    'startdate' => $periodData['startdate'],
                    'visible' => 1,
                    'enablecompletion' => 1,
                    'customfield_periode_brone' => $period,
                    'customfield_sks_brone' => $sks === null ? '' : (string) $sks,
                    'customfield_fakultas_brone' => 'Ilmu Komputer',
                    'customfield_prodi_brone' => 'Teknik Informatika',
                    'customfield_jenjang_brone' => 'Sarjana (S1)',
                ]);
            }

            $context = context_course::instance($course->id);

            if (!is_enrolled($context, $admin)) {
                $instance = false;

                foreach (enrol_get_instances($course->id, true) as $enrolinstance) {
                    if ($enrolinstance->enrol === 'manual') {
                        $instance = $enrolinstance;
                        break;
                    }
                }

                if (!$instance) {
                    $instanceid = $manual->add_default_instance($course);

                    $instance = $DB->get_record(
                        'enrol',
                        ['id' => $instanceid],
                        '*',
                        MUST_EXIST
                    );
                }

                $manual->enrol_user(
                    $instance,
                    $admin->id,
                    $student
                );
            }

            $number++;
        }
    }

    $transaction->allow_commit();

    echo 'Mata kuliah demonstrasi diproses: ' . $number . PHP_EOL;

} catch (\Throwable $exception) {
    $transaction->rollback($exception);
}
