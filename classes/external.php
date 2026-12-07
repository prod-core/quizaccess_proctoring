<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Extrarnal for the quizaccess_proctoring plugin.
 *
 * @package   quizaccess_proctoring
 * @copyright 2020 Brain Station 23
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

use quizaccess_proctoring\shared_lib as NED;

require_once($CFG->libdir.'/externallib.php');

/**
 * External class.
 *
 * @package quizaccess_proctoring
 * @copyright 2020 Brain Station 23
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizaccess_proctoring_external extends external_api
{

    /**
     * Set the cam shots parameters.
     *
     * @return external_function_parameters
     */
    public static function get_camshots_parameters (){
        return new external_function_parameters(
            [
                'courseid' => new external_value(PARAM_INT, 'camshot course id'),
                'cmid' => new external_value(PARAM_INT, 'camshot cmid id'),
                'userid' => new external_value(PARAM_INT, 'camshot user id')
            ]
        );
    }

    /**
     * Get the cam shots as service.
     *
     * @param mixed $courseid course id.
     * @param mixed $cmid course module id.
     * @param mixed $userid user id.
     *
     * @return array
     * @throws dml_exception
     * @throws invalid_parameter_exception
     * @throws moodle_exception
     * @throws required_capability_exception
     */
    public static function get_camshots($courseid, $cmid, $userid){
        global $DB, $USER;

        $params = [
            'courseid' => $courseid,
            'cmid' => $cmid,
            'userid' => $userid
        ];

        // Validate the params.
        $params = self::validate_parameters(self::get_camshots_parameters(), $params);

        $cm = get_coursemodule_from_id('quiz', (int)$params['cmid'], 0, false, MUST_EXIST);
        if ((int)$cm->course !== (int)$params['courseid']) {
            throw new invalid_parameter_exception('Course ID does not match the course module');
        }
        $context = \context_module::instance($cm->id);
        $params['cmid'] = (int)$cm->id;
        $params['courseid'] = (int)$cm->course;

        // Default value for userid.
        if (empty($params['userid'])){
            $params['userid'] = $USER->id;
        }
        $params['userid'] = (int)$params['userid'];

        self::request_user_require_capability($params, $context, $USER);

        $warnings = [];
        $camshots = $DB->get_records(NED::TABLE_LOG, $params, 'id DESC');

        $returnedcamhosts = [];

        foreach ($camshots as $camshot){
            if ($camshot->webcampicture !== ''){
                $returnedcamhosts[] = [
                    'courseid' => $camshot->courseid,
                    'cmid' => $camshot->cmid,
                    'userid' => $camshot->userid,
                    'webcampicture' => $camshot->webcampicture,
                    'timemodified' => $camshot->timemodified,
                ];

            }
        }

        $result = [];
        $result['camshots'] = $returnedcamhosts;
        $result['warnings'] = $warnings;
        return $result;
    }

    /**
     * Cam shot return parameters.
     *
     * @return external_single_structure
     */
    public static function get_camshots_returns(){
        return new external_single_structure(
            [
                'camshots' => new external_multiple_structure(
                    new external_single_structure(
                        [
                            'courseid' => new external_value(PARAM_NOTAGS, 'camshot course id'),
                            'cmid' => new external_value(PARAM_NOTAGS, 'camshot cmid id'),
                            'userid' => new external_value(PARAM_NOTAGS, 'camshot user id'),
                            'webcampicture' => new external_value(PARAM_RAW, 'camshot webcam photo'),
                            'timemodified' => new external_value(PARAM_NOTAGS, 'camshot time modified'),
                        ]
                    ),
                    'list of camshots'
                ),
                'warnings' => new external_warnings()
            ]
        );
    }


    /**
     * Store parameters.
     *
     * @return external_function_parameters
     */
    public static function send_camshot_parameters (){
        return new external_function_parameters(
            [
                'courseid' => new external_value(PARAM_INT, 'course id'),
                'screenshotid' => new external_value(PARAM_INT, 'screenshot id'),
                'cmid' => new external_value(PARAM_INT, 'screenshot cm id'),
                'webcampicture' => new external_value(PARAM_RAW, 'webcam photo'),
                'imagetype' => new external_value(PARAM_INT, 'image type')
            ]
        );
    }

    /**
     * Store the Cam shots in Moodle subsystems and insert in log table
     *
     * @param mixed $courseid
     * @param mixed $screenshotid
     * @param mixed $cmid cmid
     * @param mixed $webcampicture
     *
     * @return array
     * @throws dml_exception
     * @throws file_exception
     * @throws invalid_parameter_exception
     * @throws stored_file_creation_exception
     */
    public static function send_camshot($courseid, $screenshotid, $cmid, $webcampicture, $imagetype){
        global $DB, $USER;

        // Validate the params.
        self::validate_parameters(
            self::send_camshot_parameters(),
            [
                'courseid' => $courseid,
                'screenshotid' => $screenshotid,
                'cmid' => $cmid,
                'webcampicture' => $webcampicture,
                'imagetype' => $imagetype
            ]
        );

        $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
        if ((int)$cm->course !== (int)$courseid) {
            throw new invalid_parameter_exception('Course ID does not match the course module');
        }
        $context = \context_module::instance($cm->id);
        $courseid = (int)$cm->course;
        $cmid = (int)$cm->id;

        $result = [];
        $warnings = [];

        if ($imagetype == 1 || $imagetype == 2){
            $record = new stdClass();
            $record->filearea = 'picture';
            $record->component = NED::$PLUGIN_NAME;
            $record->filepath = '';
            $record->itemid = $screenshotid;
            $record->license = '';
            $record->author = '';

            if ($imagetype == 1){
                $prefixname = 'webcam-';
                $url_name = 'webcampicture';
                $camshot = $DB->get_record(NED::TABLE_LOG, ['id' => $screenshotid]);
                $status = $camshot->status ?? 0;
                $table = NED::TABLE_LOG;
            } else {
                // $imagetype = 2
                $prefixname = 'screenshot-';
                $url_name = 'screenshot';
                $status = 0;
                $table = NED::TABLE_SCREENSHOT;
            }

            $fs = get_file_storage();
            $record->filepath = file_correct_filepath($record->filepath);

            // For base64 to file.
            $data = $webcampicture;
            list($type, $data) = explode(';', $data);
            list(, $data) = explode(',', $data);
            $data = base64_decode($data);
            $filename = join('_', [$prefixname.$screenshotid, $USER->id, $courseid, time(), rand(1, 1000).'.png']);

            $data = self::add_timecode_to_image($data);
            $record->courseid = $courseid;
            $record->filename = $filename;
            $record->contextid = $context->id;
            $record->userid = $USER->id;

            $file = $fs->create_file_from_string($record, $data);
            $url = NED::file_get_pluginfile_url($file, false);

            $record = new stdClass();
            $record->courseid = $courseid;
            $record->cmid = $cmid;
            $record->userid = $USER->id;
            $record->$url_name = "{$url}";
            $record->timemodified = time();
            $record->status = $status;
            $screenshotid = $DB->insert_record($table, $record, true);

            $result['screenshotid'] = $screenshotid;
        } else {
            $result['screenshotid'] = 100;
        }

        $result['warnings'] = $warnings;
        return $result;
    }


    /**
     * Cam shots return parameters.
     *
     * @return external_single_structure
     */
    public static function send_camshot_returns(){
        return new external_single_structure(
            [
                'screenshotid' => new external_value(PARAM_INT, 'screenshot sent id'),
                'warnings' => new external_warnings()
            ]
        );
    }



    /**
     * Check user capability
     * @param array $params
     * @param context $context
     * @param $USER
     * @return void
     * @throws dml_exception
     * @throws moodle_exception
     * @throws required_capability_exception
     */
    protected static function request_user_require_capability(array $params, context $context, $USER){
        $user = core_user::get_user($params['userid'], '*', MUST_EXIST);
        core_user::require_active_user($user);

        // Extra checks so only users with permissions can view other users reports.
        if ($USER->id != $user->id){
            require_capability('quizaccess/proctoring:viewreport', $context);
        }
    }

    /**
     * Adds timestamp information to captured image.
     * @param $data
     * @return string
     */
    private static function add_timecode_to_image ($data){
        global $CFG;

        $image = imagecreatefromstring($data);
        imagefilledrectangle($image, 0, 0, 120, 22, imagecolorallocatealpha($image, 255, 255, 255, 60));
        imagefttext($image, 9, 0, 4, 16, imagecolorallocate($image, 0, 0, 0),
            $CFG->dirroot . '/mod/quiz/accessrule/proctoring/assets/Roboto-Light.ttf', date('d-m-Y H:i:s') );
        ob_start();
        imagepng($image);
        $data = ob_get_clean();
        ob_end_clean();
        imagedestroy($image);
        return $data;
    }

    /**
     * Store parameters.
     *
     * @return external_function_parameters
     */
    public static function validate_face_parameters (){
        return new external_function_parameters(
            [
                'courseid' => new external_value(PARAM_INT, 'course id'),
                'cmid' => new external_value(PARAM_INT, 'cm id'),
                'webcampicture' => new external_value(PARAM_RAW, 'webcam photo'),
            ]
        );
    }

    /**
     * Store the Cam shots in Moodle subsystems and insert in log table
     *
     * @param mixed $courseid
     * @param mixed $cmid cmid
     * @param mixed $webcampicture
     *
     * @return array
     * @throws dml_exception
     * @throws file_exception
     * @throws invalid_parameter_exception
     * @throws stored_file_creation_exception
     */
    public static function validate_face($courseid, $cmid, $webcampicture){
        global $DB, $USER, $CFG;

        // Validate the params.
        self::validate_parameters(
            self::validate_face_parameters(),
            [
                'courseid' => $courseid,
                'cmid' => $cmid,
                'webcampicture' => $webcampicture
            ]
        );

        $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
        if ((int)$cm->course !== (int)$courseid) {
            throw new invalid_parameter_exception('Course ID does not match the course module');
        }
        $courseid = (int)$cm->course;
        $cmid = (int)$cm->id;
        $context = \context_module::instance($cm->id);

        $warnings = [];
        $screenshotid = time();
        $record = new stdClass();
        $record->filearea = 'picture';
        $record->component = 'quizaccess_proctoring';
        $record->filepath = '';
        $record->itemid = $screenshotid;
        $record->license = '';
        $record->author = '';

        $fs = get_file_storage();
        $record->filepath = file_correct_filepath($record->filepath);

        // For base64 to file.
        $data = $webcampicture;
        list($type, $data) = explode(';', $data);
        list(, $data) = explode(',', $data);
        $data = base64_decode($data);
        $filename = 'webcam-' . $screenshotid . '-' . $USER->id . '-' . $courseid . '-' . time() . rand(1, 1000) . '.png';

        $data = self::add_timecode_to_image($data);

        $record->courseid = $courseid;
        $record->filename = $filename;
        $record->contextid = $context->id;
        $record->userid = $USER->id;

        $fs->create_file_from_string($record, $data);

        $url = moodle_url::make_pluginfile_url(
            $context->id,
            $record->component,
            $record->filearea,
            $record->itemid,
            $record->filepath,
            $record->filename,
            false
        );

        $record = new stdClass();
        $record->courseid = $courseid;
        $record->cmid = $cmid;
        $record->userid = $USER->id;
        $record->webcampicture = "{$url}";
        $record->status = $screenshotid;
        $record->timemodified = time();
        $screenshotid = $DB->insert_record(NED::TABLE_LOG, $record, true);

        // Face check.
        require_once($CFG->dirroot.'/mod/quiz/accessrule/proctoring/lib.php');
        $method = NED::get_config("fcmethod");
        if ($method == "AWS"){
            aws_analyze_specific_image($screenshotid);
        } elseif ($method == "BS"){
            bs_analyze_specific_image($screenshotid);
        } else {
            $status = "failed";
        }

        $currentdata = $DB->get_record(NED::TABLE_LOG, ['id' => $screenshotid]);
        $awsscore = $currentdata->awsscore;
        $threshhold = (int)NED::get_config('awsfcthreshold');

        if ($awsscore > $threshhold){
            $status = "success";
        } else {
            $status = "failed";
        }

        $result = [];
        $result['screenshotid'] = $screenshotid;
        $result['status'] = $status;
        $result['warnings'] = $warnings;
        return $result;
    }


    /**
     * Cam shots return parameters.
     *
     * @return external_single_structure
     */
    public static function validate_face_returns(){
        return new external_single_structure(
            [
                'screenshotid' => new external_value(PARAM_INT, 'screenshot sent id'),
                'status' => new external_value(PARAM_TEXT, 'validation response'),
                'warnings' => new external_warnings()
            ]
        );
    }
}
