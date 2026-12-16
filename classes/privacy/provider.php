<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_chronifycompliance\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\provider as metadata_provider;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\core_userlist_provider;
use core_privacy\local\request\plugin\provider as plugin_provider;
use core_privacy\local\request\transform;
use core_privacy\local\request\user_preference_provider;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider for Chronify.Compliance.
 *
 * The plugin stores no learner data. It keeps the id of users who ignored a finding, applied or
 * undid a fix, started a scan or requested a link check, and of the user who last changed each
 * record (usermodified), as an audit trail of configuration changes. Deleting a user's data
 * anonymizes these ids (sets them to 0) so the audit trail and undo information survive.
 * Notifications about new Critical findings are stored by the core message subsystem.
 * Tables listed in NO_USER_DATA hold counts, settings or site-wide results and no user ids.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements core_userlist_provider, metadata_provider, plugin_provider, user_preference_provider {
    /** @var string[] Tables without user ids: site or course totals, dataset state, framework results, scores. */
    public const NO_USER_DATA = [
        'local_chronifycompliance_refresh', 'local_chronifycompliance_siteday', 'local_chronifycompliance_scormev',
        'local_chronifycompliance_score', 'local_chronifycompliance_fwresult', 'local_chronifycompliance_enrolfact',
        'local_chronifycompliance_filefact', 'local_chronifycompliance_pluginfact', 'local_chronifycompliance_scormfact',
        'local_chronifycompliance_taskday', 'local_chronifycompliance_datasum', 'local_chronifycompliance_qitem',
        'local_chronifycompliance_gcourse', 'local_chronifycompliance_dropstep', 'local_chronifycompliance_dropcourse',
        'local_chronifycompliance_ctcourse', 'local_chronifycompliance_bitem', 'local_chronifycompliance_citem',
        'local_chronifycompliance_fitem', 'local_chronifycompliance_fforum', 'local_chronifycompliance_hitem',
        'local_chronifycompliance_fbresp', 'local_chronifycompliance_fbrate', 'local_chronifycompliance_fbitem',
        'local_chronifycompliance_msgcourse', 'local_chronifycompliance_gwait', 'local_chronifycompliance_tscourse',
        'local_chronifycompliance_qques', 'local_chronifycompliance_qbq', 'local_chronifycompliance_qbcat',
        'local_chronifycompliance_attsess', 'local_chronifycompliance_readycourse', 'local_chronifycompliance_gband',
        'local_chronifycompliance_acsum', 'local_chronifycompliance_acact', 'local_chronifycompliance_timecourse',
        'local_chronifycompliance_timecm', 'local_chronifycompliance_timesite', 'local_chronifycompliance_cscore',
        'local_chronifycompliance_msglog', 'local_chronifycompliance_cweek', 'local_chronifycompliance_nlog',
        'local_chronifycompliance_askpair', 'local_chronifycompliance_withdraw', 'local_chronifycompliance_warnday',
        'local_chronifycompliance_content', 'local_chronifycompliance_pattern',
    ];
    /** @var string Who was told about which problem; user id 0 is what a change notification saw. */
    private const NOTIFY_TABLE = 'local_chronifycompliance_nsent';
    /** @var array User id columns of tables with a course id (the site id means the system context). */
    private const COURSE_TABLES = [
        'local_chronifycompliance_finding' => ['ignoredby', 'usermodified'],
        'local_chronifycompliance_fixlog' => ['userid', 'undoneby', 'usermodified'],
        'local_chronifycompliance_linkcheck' => ['requestedby', 'usermodified'],
        'local_chronifycompliance_audit' => ['usermodified'],
        'local_chronifycompliance_link' => ['usermodified'],
        'local_chronifycompliance_fixplan' => ['appliedby', 'usermodified'],
        'local_chronifycompliance_expert' => ['userid', 'usermodified'],
        'local_chronifycompliance_cchange' => ['userid'],
    ];
    /** @var string[] Data layer tables about a learner's own activity, keyed by user id and course id. */
    private const ACTIVITY_TABLES = ['local_chronifycompliance_actday', 'local_chronifycompliance_compl',
        'local_chronifycompliance_progress', 'local_chronifycompliance_asub', 'local_chronifycompliance_gfact',
        'local_chronifycompliance_qatt', 'local_chronifycompliance_modview', 'local_chronifycompliance_dropuser',
        'local_chronifycompliance_ctime', 'local_chronifycompliance_fpost', 'local_chronifycompliance_hatt',
        'local_chronifycompliance_sesday', 'local_chronifycompliance_attlog', 'local_chronifycompliance_attuser',
        'local_chronifycompliance_recert', 'local_chronifycompliance_dismiss'];
    /** @var array Columns naming a teacher in data layer tables with a course id (set to 0 when the teacher goes). */
    private const STAFF_TABLES = [
        'local_chronifycompliance_asub' => ['graderid'],
        'local_chronifycompliance_aitem' => ['teacherid'],
        'local_chronifycompliance_gteacher' => ['teacherid'],
        'local_chronifycompliance_recert' => ['resetby'],
        'local_chronifycompliance_dismiss' => ['byuserid'],
        'local_chronifycompliance_contact' => ['byuserid'],
    ];
    /** @var string[] Data layer tables about a person's account, keyed by user id only (system context). */
    private const PERSON_TABLES = ['local_chronifycompliance_people', 'local_chronifycompliance_userfield',
        'local_chronifycompliance_template', 'local_chronifycompliance_cert', 'local_chronifycompliance_bissue',
        'local_chronifycompliance_ucomp', 'local_chronifycompliance_msgfact', 'local_chronifycompliance_sesstate',
        'local_chronifycompliance_odue', 'local_chronifycompliance_aiact', 'local_chronifycompliance_timebeat',
        'local_chronifycompliance_timeday', 'local_chronifycompliance_timesess', 'local_chronifycompliance_timeuc',
        'local_chronifycompliance_timeuser', 'local_chronifycompliance_fwreview', 'local_chronifycompliance_dash',
        'local_chronifycompliance_activehour', 'local_chronifycompliance_seqin',
        'local_chronifycompliance_contact', 'local_chronifycompliance_ailog', 'local_chronifycompliance_aiconv',
        'local_chronifycompliance_aimsg', 'local_chronifycompliance_aitask'];
    /** @var array User id columns of site-wide tables (system context). */
    private const SITE_TABLES = [
        'local_chronifycompliance_scan' => ['startedby', 'usermodified'],
        'local_chronifycompliance_pkg' => ['usermodified'],
        'local_chronifycompliance_connect' => ['usermodified'],
        'local_chronifycompliance_nrule' => ['usermodified'],
        'local_chronifycompliance_askword' => ['usermodified'],
        'local_chronifycompliance_term' => ['usermodified'],
    ];

    /**
     * Describe the stored personal data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_chronifycompliance_finding', [
            'ignoredby' => 'privacy:metadata:finding:ignoredby',
            'ignorereason' => 'privacy:metadata:finding:ignorereason',
            'timeignored' => 'privacy:metadata:finding:timeignored',
            'usermodified' => 'privacy:metadata:usermodified',
        ], 'privacy:metadata:finding');
        $collection->add_database_table('local_chronifycompliance_expert', [
            'userid' => 'privacy:metadata:expert:userid',
            'usermodified' => 'privacy:metadata:usermodified',
            'checkid' => 'privacy:metadata:expert:checkid',
            'team' => 'privacy:metadata:expert:team',
            'timecreated' => 'privacy:metadata:expert:timecreated',
        ], 'privacy:metadata:expert');
        $collection->add_database_table('local_chronifycompliance_cchange', [
            'userid' => 'privacy:metadata:cchange:userid',
            'target' => 'privacy:metadata:cchange:target',
            'name' => 'privacy:metadata:cchange:name',
            'timecreated' => 'privacy:metadata:cchange:timecreated',
        ], 'privacy:metadata:cchange');
        $collection->add_database_table('local_chronifycompliance_fixlog', [
            'userid' => 'privacy:metadata:fixlog:userid',
            'undoneby' => 'privacy:metadata:fixlog:undoneby',
            'timecreated' => 'privacy:metadata:fixlog:timecreated',
            'timeundone' => 'privacy:metadata:fixlog:timeundone',
            'usermodified' => 'privacy:metadata:usermodified',
        ], 'privacy:metadata:fixlog');
        $collection->add_database_table('local_chronifycompliance_scan', [
            'startedby' => 'privacy:metadata:scan:startedby',
            'timestarted' => 'privacy:metadata:scan:timestarted',
            'usermodified' => 'privacy:metadata:usermodified',
        ], 'privacy:metadata:scan');
        $collection->add_database_table('local_chronifycompliance_linkcheck', [
            'requestedby' => 'privacy:metadata:linkcheck:requestedby',
            'timecreated' => 'privacy:metadata:linkcheck:timecreated',
            'usermodified' => 'privacy:metadata:usermodified',
        ], 'privacy:metadata:linkcheck');
        foreach (['audit', 'link', 'pkg'] as $table) {
            $collection->add_database_table('local_chronifycompliance_' . $table, [
                'usermodified' => 'privacy:metadata:usermodified',
                'timemodified' => 'privacy:metadata:timemodified',
            ], 'privacy:metadata:' . $table);
        }
        $collection->add_database_table('local_chronifycompliance_fixplan', [
            'appliedby' => 'privacy:metadata:fixplan:appliedby',
            'timeapplied' => 'privacy:metadata:fixplan:timeapplied',
            'usermodified' => 'privacy:metadata:usermodified',
        ], 'privacy:metadata:fixplan');
        $collection->add_database_table('local_chronifycompliance_connect', [
            'usermodified' => 'privacy:metadata:connect:usermodified',
            'timeconsented' => 'privacy:metadata:connect:timeconsented',
        ], 'privacy:metadata:connect');
        $collection->add_database_table('local_chronifycompliance_actday', [
            'userid' => 'privacy:metadata:actday:userid',
            'courseid' => 'privacy:metadata:actday:courseid',
            'day' => 'privacy:metadata:actday:day',
            'events' => 'privacy:metadata:actday:events',
        ], 'privacy:metadata:actday');
        $collection->add_database_table('local_chronifycompliance_compl', [
            'userid' => 'privacy:metadata:compl:userid',
            'courseid' => 'privacy:metadata:compl:courseid',
            'timecompleted' => 'privacy:metadata:compl:timecompleted',
        ], 'privacy:metadata:compl');
        $collection->add_database_table('local_chronifycompliance_progress', [
            'userid' => 'privacy:metadata:progress:userid',
            'courseid' => 'privacy:metadata:progress:courseid',
            'timeenrolled' => 'privacy:metadata:progress:timeenrolled',
            'timecompleted' => 'privacy:metadata:progress:timecompleted',
            'progress' => 'privacy:metadata:progress:progress',
            'lastaccess' => 'privacy:metadata:progress:lastaccess',
            'risk' => 'privacy:metadata:progress:risk',
            'reasons' => 'privacy:metadata:progress:reasons',
            'parts' => 'privacy:metadata:progress:parts',
            'dismissed' => 'privacy:metadata:progress:dismissed',
            'finishby' => 'privacy:metadata:progress:finishby',
            'nextcmid' => 'privacy:metadata:progress:nextcmid',
        ], 'privacy:metadata:progress');
        $collection->add_database_table('local_chronifycompliance_fpost', [
            'userid' => 'privacy:metadata:fpost:userid',
            'courseid' => 'privacy:metadata:fpost:courseid',
            'created' => 'privacy:metadata:fpost:created',
            'replytime' => 'privacy:metadata:fpost:replytime',
        ], 'privacy:metadata:fpost');
        $collection->add_database_table('local_chronifycompliance_hatt', [
            'userid' => 'privacy:metadata:hatt:userid',
            'courseid' => 'privacy:metadata:hatt:courseid',
            'finished' => 'privacy:metadata:hatt:finished',
            'score' => 'privacy:metadata:hatt:score',
            'timemodified' => 'privacy:metadata:hatt:timemodified',
        ], 'privacy:metadata:hatt');
        $collection->add_database_table('local_chronifycompliance_sesday', [
            'userid' => 'privacy:metadata:sesday:userid',
            'courseid' => 'privacy:metadata:sesday:courseid',
            'day' => 'privacy:metadata:sesday:day',
            'seconds' => 'privacy:metadata:sesday:seconds',
            'sessions' => 'privacy:metadata:sesday:sessions',
        ], 'privacy:metadata:sesday');
        $collection->add_database_table('local_chronifycompliance_sesstate', [
            'userid' => 'privacy:metadata:sesstate:userid',
            'courseid' => 'privacy:metadata:sesstate:courseid',
            'lasttime' => 'privacy:metadata:sesstate:lasttime',
        ], 'privacy:metadata:sesstate');
        $collection->add_database_table('local_chronifycompliance_gteacher', [
            'teacherid' => 'privacy:metadata:gteacher:teacherid',
            'courseid' => 'privacy:metadata:gteacher:courseid',
            'lastaccess' => 'privacy:metadata:gteacher:lastaccess',
        ], 'privacy:metadata:gteacher');
        $collection->add_database_table('local_chronifycompliance_msgfact', [
            'userid' => 'privacy:metadata:msgfact:userid',
            'courseid' => 'privacy:metadata:msgfact:courseid',
            'day' => 'privacy:metadata:msgfact:day',
            'messages' => 'privacy:metadata:msgfact:messages',
            'unread' => 'privacy:metadata:msgfact:unread',
        ], 'privacy:metadata:msgfact');
        $collection->add_database_table('local_chronifycompliance_modview', [
            'userid' => 'privacy:metadata:modview:userid',
            'courseid' => 'privacy:metadata:modview:courseid',
            'cmid' => 'privacy:metadata:modview:cmid',
            'timefirst' => 'privacy:metadata:modview:timefirst',
            'timelast' => 'privacy:metadata:modview:timelast',
        ], 'privacy:metadata:modview');
        $collection->add_database_table('local_chronifycompliance_dropuser', [
            'userid' => 'privacy:metadata:dropuser:userid',
            'courseid' => 'privacy:metadata:dropuser:courseid',
            'furthest' => 'privacy:metadata:dropuser:furthest',
            'lastseen' => 'privacy:metadata:dropuser:lastseen',
        ], 'privacy:metadata:dropuser');
        $collection->add_database_table('local_chronifycompliance_ctime', [
            'userid' => 'privacy:metadata:ctime:userid',
            'courseid' => 'privacy:metadata:ctime:courseid',
            'timeenrolled' => 'privacy:metadata:ctime:timeenrolled',
            'timecompleted' => 'privacy:metadata:ctime:timecompleted',
        ], 'privacy:metadata:ctime');
        $collection->add_database_table('local_chronifycompliance_cert', [
            'userid' => 'privacy:metadata:cert:userid',
            'name' => 'privacy:metadata:cert:name',
            'timecompleted' => 'privacy:metadata:cert:timecompleted',
            'expires' => 'privacy:metadata:cert:expires',
        ], 'privacy:metadata:cert');
        $collection->add_database_table('local_chronifycompliance_odue', [
            'userid' => 'privacy:metadata:odue:userid',
            'name' => 'privacy:metadata:odue:name',
            'due' => 'privacy:metadata:odue:due',
            'timecompleted' => 'privacy:metadata:odue:timecompleted',
            'progress' => 'privacy:metadata:odue:progress',
            'lastaccess' => 'privacy:metadata:odue:lastaccess',
        ], 'privacy:metadata:odue');
        $collection->add_database_table('local_chronifycompliance_timebeat', [
            'userid' => 'privacy:metadata:timebeat:userid',
            'courseid' => 'privacy:metadata:timebeat:courseid',
            'seconds' => 'privacy:metadata:timebeat:seconds',
            'timecreated' => 'privacy:metadata:timebeat:timecreated',
        ], 'privacy:metadata:timebeat');
        $collection->add_database_table('local_chronifycompliance_timeday', [
            'userid' => 'privacy:metadata:timeday:userid',
            'courseid' => 'privacy:metadata:timeday:courseid',
            'cmid' => 'privacy:metadata:timeday:cmid',
            'kind' => 'privacy:metadata:timeday:kind',
            'day' => 'privacy:metadata:timeday:day',
            'seconds' => 'privacy:metadata:timeday:seconds',
        ], 'privacy:metadata:timeday');
        $collection->add_database_table('local_chronifycompliance_activehour', [
            'userid' => 'privacy:metadata:activehour:userid',
            'counts' => 'privacy:metadata:activehour:counts',
            'usualhour' => 'privacy:metadata:activehour:usualhour',
        ], 'privacy:metadata:activehour');
        $collection->add_database_table('local_chronifycompliance_ailog', [
            'userid' => 'privacy:metadata:ailog:userid',
            'question' => 'privacy:metadata:ailog:question',
            'toolnames' => 'privacy:metadata:ailog:toolnames',
            'tokensin' => 'privacy:metadata:ailog:tokens',
            'names' => 'privacy:metadata:ailog:names',
            'namecount' => 'privacy:metadata:ailog:namecount',
            'calls' => 'privacy:metadata:ailog:calls',
            'timecreated' => 'privacy:metadata:ailog:timecreated',
        ], 'privacy:metadata:ailog');
        $collection->add_database_table('local_chronifycompliance_aiconv', [
            'userid' => 'privacy:metadata:aiconv:userid',
            'title' => 'privacy:metadata:aiconv:title',
            'timemodified' => 'privacy:metadata:aiconv:timemodified',
        ], 'privacy:metadata:aiconv');
        $collection->add_database_table('local_chronifycompliance_aimsg', [
            'userid' => 'privacy:metadata:aimsg:userid',
            'text' => 'privacy:metadata:aimsg:text',
            'blocks' => 'privacy:metadata:aimsg:blocks',
            'timecreated' => 'privacy:metadata:aimsg:timecreated',
        ], 'privacy:metadata:aimsg');
        $collection->add_database_table('local_chronifycompliance_aitask', [
            'userid' => 'privacy:metadata:aitask:userid',
            'createdby' => 'privacy:metadata:aitask:createdby',
            'personid' => 'privacy:metadata:aitask:personid',
            'title' => 'privacy:metadata:aitask:title',
            'duedate' => 'privacy:metadata:aitask:duedate',
            'status' => 'privacy:metadata:aitask:status',
            'timecreated' => 'privacy:metadata:aitask:timecreated',
        ], 'privacy:metadata:aitask');
        // Only when an administrator connects AI: questions and the plugin's data within the asker's scope.
        $collection->add_external_location_link('aiprovider', [
            'question' => 'privacy:metadata:aiprovider:question',
            'data' => 'privacy:metadata:aiprovider:data',
            'names' => 'privacy:metadata:aiprovider:names',
        ], 'privacy:metadata:aiprovider');
        $collection->add_database_table('local_chronifycompliance_contact', [
            'userid' => 'privacy:metadata:contact:userid',
            'courseid' => 'privacy:metadata:contact:courseid',
            'byuserid' => 'privacy:metadata:contact:byuserid',
            'timecreated' => 'privacy:metadata:contact:timecreated',
        ], 'privacy:metadata:contact');
        $collection->add_database_table('local_chronifycompliance_seqin', [
            'userid' => 'privacy:metadata:seqin:userid',
            'courseid' => 'privacy:metadata:seqin:courseid',
            'step' => 'privacy:metadata:seqin:step',
            'timejoined' => 'privacy:metadata:seqin:timejoined',
            'reason' => 'privacy:metadata:seqin:reason',
        ], 'privacy:metadata:seqin');
        $collection->add_database_table('local_chronifycompliance_timesess', [
            'userid' => 'privacy:metadata:timesess:userid',
            'timestart' => 'privacy:metadata:timesess:timestart',
            'timeend' => 'privacy:metadata:timesess:timeend',
            'seconds' => 'privacy:metadata:timesess:seconds',
        ], 'privacy:metadata:timesess');
        $collection->add_database_table('local_chronifycompliance_timeuc', [
            'userid' => 'privacy:metadata:timeuc:userid',
            'courseid' => 'privacy:metadata:timeuc:courseid',
            'seconds' => 'privacy:metadata:timeuc:seconds',
        ], 'privacy:metadata:timeuc');
        $collection->add_database_table('local_chronifycompliance_timeuser', [
            'userid' => 'privacy:metadata:timeuser:userid',
            'seconds' => 'privacy:metadata:timeuser:seconds',
        ], 'privacy:metadata:timeuser');
        $collection->add_database_table('local_chronifycompliance_aiact', [
            'userid' => 'privacy:metadata:aiact:userid',
            'courseid' => 'privacy:metadata:aiact:courseid',
            'action' => 'privacy:metadata:aiact:action',
            'provider' => 'privacy:metadata:aiact:provider',
            'success' => 'privacy:metadata:aiact:success',
            'tokens' => 'privacy:metadata:aiact:tokens',
            'timecreated' => 'privacy:metadata:aiact:timecreated',
        ], 'privacy:metadata:aiact');
        $collection->add_database_table('local_chronifycompliance_attlog', [
            'userid' => 'privacy:metadata:attlog:userid',
            'courseid' => 'privacy:metadata:attlog:courseid',
            'sessdate' => 'privacy:metadata:attlog:sessdate',
            'kind' => 'privacy:metadata:attlog:kind',
        ], 'privacy:metadata:attlog');
        $collection->add_database_table('local_chronifycompliance_attuser', [
            'userid' => 'privacy:metadata:attuser:userid',
            'courseid' => 'privacy:metadata:attuser:courseid',
            'lastsession' => 'privacy:metadata:attuser:lastsession',
        ], 'privacy:metadata:attuser');
        $collection->add_database_table('local_chronifycompliance_bissue', [
            'userid' => 'privacy:metadata:bissue:userid',
            'badgeid' => 'privacy:metadata:bissue:badgeid',
            'dateissued' => 'privacy:metadata:bissue:dateissued',
        ], 'privacy:metadata:bissue');
        $collection->add_database_table('local_chronifycompliance_ucomp', [
            'userid' => 'privacy:metadata:ucomp:userid',
            'competencyid' => 'privacy:metadata:ucomp:competencyid',
            'state' => 'privacy:metadata:ucomp:state',
        ], 'privacy:metadata:ucomp');
        $collection->add_database_table('local_chronifycompliance_asub', [
            'userid' => 'privacy:metadata:asub:userid',
            'courseid' => 'privacy:metadata:asub:courseid',
            'timesubmitted' => 'privacy:metadata:asub:timesubmitted',
            'late' => 'privacy:metadata:asub:late',
            'timegraded' => 'privacy:metadata:asub:timegraded',
            'graderid' => 'privacy:metadata:asub:graderid',
        ], 'privacy:metadata:asub');
        $collection->add_database_table('local_chronifycompliance_aitem', [
            'teacherid' => 'privacy:metadata:aitem:teacherid',
        ], 'privacy:metadata:aitem');
        $collection->add_database_table('local_chronifycompliance_gfact', [
            'userid' => 'privacy:metadata:gfact:userid',
            'courseid' => 'privacy:metadata:gfact:courseid',
            'percent' => 'privacy:metadata:gfact:percent',
            'passed' => 'privacy:metadata:gfact:passed',
        ], 'privacy:metadata:gfact');
        $collection->add_database_table('local_chronifycompliance_qatt', [
            'userid' => 'privacy:metadata:qatt:userid',
            'courseid' => 'privacy:metadata:qatt:courseid',
            'score' => 'privacy:metadata:qatt:score',
            'passed' => 'privacy:metadata:qatt:passed',
            'timefinish' => 'privacy:metadata:qatt:timefinish',
            'duration' => 'privacy:metadata:qatt:duration',
        ], 'privacy:metadata:qatt');
        $collection->add_database_table('local_chronifycompliance_recert', [
            'userid' => 'privacy:metadata:recert:userid',
            'courseid' => 'privacy:metadata:recert:courseid',
            'timecompleted' => 'privacy:metadata:recert:timecompleted',
            'grade' => 'privacy:metadata:recert:grade',
            'certificate' => 'privacy:metadata:recert:certificate',
            'timereset' => 'privacy:metadata:recert:timereset',
            'resetby' => 'privacy:metadata:recert:resetby',
        ], 'privacy:metadata:recert');
        $collection->add_database_table('local_chronifycompliance_dismiss', [
            'userid' => 'privacy:metadata:dismiss:userid',
            'courseid' => 'privacy:metadata:dismiss:courseid',
            'reasons' => 'privacy:metadata:dismiss:reasons',
            'note' => 'privacy:metadata:dismiss:note',
            'byuserid' => 'privacy:metadata:dismiss:byuserid',
            'timecreated' => 'privacy:metadata:dismiss:timecreated',
        ], 'privacy:metadata:dismiss');
        $collection->add_database_table('local_chronifycompliance_fwreview', [
            'userid' => 'privacy:metadata:fwreview:userid',
            'name' => 'privacy:metadata:fwreview:name',
            'role' => 'privacy:metadata:fwreview:role',
            'note' => 'privacy:metadata:fwreview:note',
            'timecreated' => 'privacy:metadata:fwreview:timecreated',
        ], 'privacy:metadata:fwreview');
        $collection->add_database_table('local_chronifycompliance_nsent', [
            'userid' => 'privacy:metadata:nsent:userid',
            'notification' => 'privacy:metadata:nsent:notification',
            'problemkey' => 'privacy:metadata:nsent:problemkey',
            'times' => 'privacy:metadata:nsent:times',
            'timefirst' => 'privacy:metadata:nsent:timefirst',
            'timelast' => 'privacy:metadata:nsent:timelast',
        ], 'privacy:metadata:nsent');
        $collection->add_database_table('local_chronifycompliance_nrule', [
            'usermodified' => 'privacy:metadata:nrule:usermodified',
            'timemodified' => 'privacy:metadata:nrule:timemodified',
        ], 'privacy:metadata:nrule');
        $collection->add_database_table('local_chronifycompliance_askword', [
            'usermodified' => 'privacy:metadata:askword:usermodified',
            'timemodified' => 'privacy:metadata:askword:timemodified',
        ], 'privacy:metadata:askword');
        $collection->add_database_table('local_chronifycompliance_term', [
            'usermodified' => 'privacy:metadata:term:usermodified',
            'timemodified' => 'privacy:metadata:term:timemodified',
        ], 'privacy:metadata:term');
        $collection->add_database_table('local_chronifycompliance_people', [
            'userid' => 'privacy:metadata:people:userid',
            'timecreated' => 'privacy:metadata:people:timecreated',
            'lastaccess' => 'privacy:metadata:people:lastaccess',
            'courses' => 'privacy:metadata:people:courses',
        ], 'privacy:metadata:people');
        $collection->add_database_table('local_chronifycompliance_userfield', [
            'userid' => 'privacy:metadata:userfield:userid',
            'field' => 'privacy:metadata:userfield:field',
            'value' => 'privacy:metadata:userfield:value',
        ], 'privacy:metadata:userfield');
        $collection->add_database_table('local_chronifycompliance_template', [
            'userid' => 'privacy:metadata:template:userid',
            'name' => 'privacy:metadata:template:name',
            'filters' => 'privacy:metadata:template:filters',
            'timecreated' => 'privacy:metadata:template:timecreated',
        ], 'privacy:metadata:template');
        $collection->add_database_table('local_chronifycompliance_dash', [
            'userid' => 'privacy:metadata:dash:userid',
            'name' => 'privacy:metadata:dash:name',
            'items' => 'privacy:metadata:dash:items',
            'schedule' => 'privacy:metadata:dash:schedule',
            'timecreated' => 'privacy:metadata:dash:timecreated',
        ], 'privacy:metadata:dash');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        foreach (\local_chronifycompliance\output\invitation::KEYS as $key) {
            $collection->add_user_preference(
                \local_chronifycompliance\output\invitation::preference($key),
                'privacy:metadata:preference:invite'
            );
        }
        $collection->add_user_preference(
            \local_chronifycompliance\fixhelp\progress::PREFERENCE,
            'privacy:metadata:preference:fixhelp'
        );
        $collection->add_user_preference(
            \local_chronifycompliance\report\catalog_prefs::PREFERENCE,
            'privacy:metadata:preference:reports'
        );
        $collection->add_user_preference(
            \local_chronifycompliance\ask\recent::PREFERENCE,
            'privacy:metadata:preference:askrecent'
        );
        $collection->add_user_preference(
            \local_chronifycompliance\review\offer::PREFERENCE,
            'privacy:metadata:preference:offer'
        );
        $collection->add_user_preference(
            \local_chronifycompliance\review\offer::FILEPREFERENCE,
            'privacy:metadata:preference:reviewfile'
        );
        return $collection;
    }

    /**
     * Export the user's preferences: when each invitation was dismissed, and the guided fix steps they ticked.
     *
     * @param int $userid
     */
    public static function export_user_preferences(int $userid): void {
        foreach (\local_chronifycompliance\output\invitation::KEYS as $key) {
            $name = \local_chronifycompliance\output\invitation::preference($key);
            $value = get_user_preferences($name, null, $userid);
            if ($value) {
                writer::export_user_preference(
                    'local_chronifycompliance',
                    $name,
                    transform::datetime((int) $value),
                    get_string('privacy:metadata:preference:invite', 'local_chronifycompliance')
                );
            }
        }
        $progress = get_user_preferences(\local_chronifycompliance\fixhelp\progress::PREFERENCE, null, $userid);
        if ($progress) {
            writer::export_user_preference(
                'local_chronifycompliance',
                \local_chronifycompliance\fixhelp\progress::PREFERENCE,
                $progress,
                get_string('privacy:metadata:preference:fixhelp', 'local_chronifycompliance')
            );
        }
        $recent = get_user_preferences(\local_chronifycompliance\ask\recent::PREFERENCE, null, $userid);
        if ($recent) {
            writer::export_user_preference(
                'local_chronifycompliance',
                \local_chronifycompliance\ask\recent::PREFERENCE,
                $recent,
                get_string('privacy:metadata:preference:askrecent', 'local_chronifycompliance')
            );
        }
        foreach (
            [
                \local_chronifycompliance\review\offer::PREFERENCE => 'offer',
                \local_chronifycompliance\review\offer::FILEPREFERENCE => 'reviewfile',
            ] as $name => $key
        ) {
            $value = get_user_preferences($name, null, $userid);
            if ($value) {
                writer::export_user_preference(
                    'local_chronifycompliance',
                    $name,
                    $value,
                    get_string('privacy:metadata:preference:' . $key, 'local_chronifycompliance')
                );
            }
        }
        $reports = get_user_preferences(\local_chronifycompliance\report\catalog_prefs::PREFERENCE, null, $userid);
        if ($reports) {
            writer::export_user_preference(
                'local_chronifycompliance',
                \local_chronifycompliance\report\catalog_prefs::PREFERENCE,
                $reports,
                get_string('privacy:metadata:preference:reports', 'local_chronifycompliance')
            );
        }
    }

    /**
     * Contexts holding data of the user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $contextlist = new contextlist();
        $system = false;
        foreach (self::COURSE_TABLES as $table => $fields) {
            foreach ($fields as $field) {
                $contextlist->add_from_sql(
                    "SELECT ctx.id
                       FROM {{$table}} t
                       JOIN {context} ctx ON ctx.instanceid = t.courseid AND ctx.contextlevel = :level
                      WHERE t.{$field} = :userid AND t.courseid <> :siteid",
                    ['userid' => $userid, 'level' => CONTEXT_COURSE, 'siteid' => SITEID]
                );
                $system = $system || $DB->record_exists($table, [$field => $userid, 'courseid' => SITEID]);
            }
        }
        foreach (self::STAFF_TABLES as $table => $fields) {
            foreach ($fields as $field) {
                $contextlist->add_from_sql(
                    "SELECT ctx.id
                       FROM {{$table}} t
                       JOIN {context} ctx ON ctx.instanceid = t.courseid AND ctx.contextlevel = :level
                      WHERE t.{$field} = :userid",
                    ['userid' => $userid, 'level' => CONTEXT_COURSE]
                );
            }
        }
        foreach (self::SITE_TABLES as $table => $fields) {
            foreach ($fields as $field) {
                $system = $system || $DB->record_exists($table, [$field => $userid]);
            }
        }
        foreach (self::ACTIVITY_TABLES as $table) {
            $contextlist->add_from_sql(
                "SELECT ctx.id
                   FROM {{$table}} t
                   JOIN {context} ctx ON ctx.instanceid = t.courseid AND ctx.contextlevel = :level
                  WHERE t.userid = :userid AND t.courseid <> :siteid",
                ['userid' => $userid, 'level' => CONTEXT_COURSE, 'siteid' => SITEID]
            );
            $system = $system || $DB->record_exists($table, ['userid' => $userid, 'courseid' => SITEID]);
        }
        foreach (self::PERSON_TABLES as $table) {
            $system = $system || $DB->record_exists($table, ['userid' => $userid]);
        }
        $system = $system || $DB->record_exists_select(
            'local_chronifycompliance_aitask',
            'createdby = :c OR personid = :p',
            ['c' => $userid, 'p' => $userid]
        );
        $system = $system || ($userid > 0 && $DB->record_exists(self::NOTIFY_TABLE, ['userid' => $userid]));
        if ($system) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        $courseid = self::get_courseid($context);
        if ($courseid === null) {
            return;
        }
        foreach (self::COURSE_TABLES as $table => $fields) {
            foreach ($fields as $field) {
                $userlist->add_from_sql(
                    $field,
                    "SELECT {$field} FROM {{$table}} WHERE courseid = :courseid AND {$field} > 0",
                    ['courseid' => $courseid]
                );
            }
        }
        foreach (self::STAFF_TABLES as $table => $fields) {
            foreach ($fields as $field) {
                $userlist->add_from_sql(
                    $field,
                    "SELECT {$field} FROM {{$table}} WHERE courseid = :courseid AND {$field} > 0",
                    ['courseid' => $courseid]
                );
            }
        }
        foreach (self::ACTIVITY_TABLES as $table) {
            $userlist->add_from_sql(
                'userid',
                "SELECT userid FROM {{$table}} WHERE courseid = :courseid",
                ['courseid' => $courseid]
            );
        }
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            foreach (self::SITE_TABLES as $table => $fields) {
                foreach ($fields as $field) {
                    $userlist->add_from_sql($field, "SELECT {$field} FROM {{$table}} WHERE {$field} > 0", []);
                }
            }
            foreach (self::PERSON_TABLES as $table) {
                $userlist->add_from_sql('userid', "SELECT userid FROM {{$table}}", []);
            }
            $userlist->add_from_sql('createdby', 'SELECT createdby FROM {local_chronifycompliance_aitask} WHERE createdby > 0', []);
            $userlist->add_from_sql('personid', 'SELECT personid FROM {local_chronifycompliance_aitask} WHERE personid > 0', []);
            $userlist->add_from_sql('userid', 'SELECT userid FROM {' . self::NOTIFY_TABLE . '} WHERE userid > 0', []);
        }
    }

    /**
     * Export the data of the user.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        $subcontext = [get_string('pluginname', 'local_chronifycompliance')];

        foreach ($contextlist->get_contexts() as $context) {
            $courseid = self::get_courseid($context);
            if ($courseid === null) {
                continue;
            }
            $data = [
                'ignored' => [], 'fixes' => [], 'scans' => [], 'linkchecks' => [], 'changed' => [],
                'activity' => [], 'completion' => [], 'progress' => [], 'account' => [], 'profilefields' => [],
                'templates' => [], 'dashboards' => [], 'expertrequests' => [], 'frameworkreviews' => [], 'coursechanges' => [],
                'submissions' => [],
                'finalgrade' => [],
                'quizattempts' => [], 'gradedbyyou' => [], 'activityviews' => [], 'furthestactivity' => [],
                'completiontime' => [], 'certifications' => [], 'badges' => [], 'competencies' => [],
                'forumposts' => [], 'h5pattempts' => [], 'messagessent' => [], 'timespent' => [],
            ];

            $days = $DB->get_records(
                'local_chronifycompliance_actday',
                ['userid' => $userid, 'courseid' => $courseid],
                'day',
                'id, day, events'
            );
            foreach ($days as $day) {
                $data['activity'][] = ['day' => (string) $day->day, 'events' => (int) $day->events];
            }
            $completed = $DB->get_field(
                'local_chronifycompliance_compl',
                'timecompleted',
                ['userid' => $userid, 'courseid' => $courseid]
            );
            if ($completed) {
                $data['completion'] = ['timecompleted' => transform::datetime($completed)];
            }
            $progress = $DB->get_records(
                'local_chronifycompliance_progress',
                ['userid' => $userid, 'courseid' => $courseid],
                'pass DESC',
                'id, timeenrolled, timecompleted, progress, lastaccess, risk',
                0,
                1
            );
            foreach ($progress as $p) {
                $data['progress'] = [
                    'timeenrolled' => transform::datetime($p->timeenrolled),
                    'timecompleted' => $p->timecompleted ? transform::datetime($p->timecompleted) : null,
                    'progress' => (int) $p->progress,
                    'lastaccess' => $p->lastaccess ? transform::datetime($p->lastaccess) : null,
                    'risk' => $p->risk === null ? null : (int) $p->risk,
                ];
            }
            foreach ($DB->get_records('local_chronifycompliance_asub', ['userid' => $userid, 'courseid' => $courseid]) as $sub) {
                $data['submissions'][] = [
                    'assignment' => (int) $sub->cmid,
                    'timesubmitted' => transform::datetime($sub->timesubmitted),
                    'late' => transform::yesno($sub->late),
                    'timegraded' => $sub->timegraded ? transform::datetime($sub->timegraded) : null,
                ];
            }
            foreach ($DB->get_records('local_chronifycompliance_gfact', ['userid' => $userid, 'courseid' => $courseid]) as $g) {
                $data['finalgrade'] = ['percent' => (float) $g->percent, 'passed' => transform::yesno($g->passed)];
            }
            foreach ($DB->get_records('local_chronifycompliance_qatt', ['userid' => $userid, 'courseid' => $courseid]) as $a) {
                $data['quizattempts'][] = [
                    'quiz' => (int) $a->cmid,
                    'attempt' => (int) $a->attempt,
                    'score' => (float) $a->score,
                    'passed' => transform::yesno($a->passed),
                    'timefinish' => transform::datetime($a->timefinish),
                    'duration' => (int) $a->duration,
                ];
            }
            foreach ($DB->get_records('local_chronifycompliance_modview', ['userid' => $userid, 'courseid' => $courseid]) as $v) {
                $data['activityviews'][] = ['activity' => (int) $v->cmid, 'first' => transform::datetime($v->timefirst),
                    'last' => transform::datetime($v->timelast)];
            }
            foreach ($DB->get_records('local_chronifycompliance_dropuser', ['userid' => $userid, 'courseid' => $courseid]) as $d) {
                $data['furthestactivity'] = ['position' => (int) $d->furthest, 'of' => (int) $d->steps,
                    'lastseen' => $d->lastseen ? transform::datetime($d->lastseen) : null];
            }
            foreach ($DB->get_records('local_chronifycompliance_ctime', ['userid' => $userid, 'courseid' => $courseid]) as $c) {
                $data['completiontime'] = ['enrolled' => transform::datetime($c->timeenrolled),
                    'completed' => transform::datetime($c->timecompleted)];
            }
            $sesdays = $DB->get_records('local_chronifycompliance_sesday', ['userid' => $userid, 'courseid' => $courseid], 'day');
            foreach ($sesdays as $d) {
                $data['timespent'][] = ['day' => (int) $d->day, 'seconds' => (int) $d->seconds, 'sessions' => (int) $d->sessions];
            }
            $marks = $DB->get_records(
                'local_chronifycompliance_attlog',
                ['userid' => $userid, 'courseid' => $courseid],
                'sessdate'
            );
            foreach ($marks as $m) {
                $data['attendance'][] = ['session' => transform::datetime($m->sessdate), 'marked' => $m->kind];
            }
            $posts = $DB->count_records('local_chronifycompliance_fpost', ['userid' => $userid, 'courseid' => $courseid]);
            if ($posts) {
                $data['forumposts'] = ['posts' => $posts];
            }
            foreach ($DB->get_records('local_chronifycompliance_hatt', ['userid' => $userid, 'courseid' => $courseid]) as $h) {
                $data['h5pattempts'][] = ['activity' => (int) $h->activityid, 'finished' => transform::yesno($h->finished),
                    'score' => $h->scored ? (float) $h->score : null, 'time' => transform::datetime($h->timemodified)];
            }
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                foreach ($DB->get_records('local_chronifycompliance_msgfact', ['userid' => $userid]) as $m) {
                    $data['messagessent'][] = ['day' => transform::date($m->day), 'messages' => (int) $m->messages];
                }
                foreach ($DB->get_records('local_chronifycompliance_cert', ['userid' => $userid]) as $c) {
                    $data['certifications'][] = ['name' => $c->name, 'completed' => transform::datetime($c->timecompleted),
                        'expires' => transform::datetime($c->expires)];
                }
                $days = $DB->get_records('local_chronifycompliance_timeday', ['userid' => $userid], 'day, courseid, cmid');
                foreach ($days as $t) {
                    $data['activetime'][] = ['day' => (int) $t->day, 'course' => (int) $t->courseid, 'activity' => (int) $t->cmid,
                        'kind' => $t->kind, 'seconds' => (int) $t->seconds];
                }
                foreach ($DB->get_records('local_chronifycompliance_aiconv', ['userid' => $userid], 'timecreated') as $c) {
                    $chat = ['title' => $c->title, 'started' => transform::datetime($c->timecreated), 'messages' => []];
                    foreach ($DB->get_records('local_chronifycompliance_aimsg', ['convid' => $c->id], 'id') as $m) {
                        $chat['messages'][] = ['from' => $m->role === 'user' ? 'you' : 'Chronify', 'text' => $m->text,
                            'time' => transform::datetime($m->timecreated)];
                    }
                    $data['chronifychats'][] = $chat;
                }
                $tasks = $DB->get_records_select(
                    'local_chronifycompliance_aitask',
                    'userid = :u OR createdby = :c OR personid = :p',
                    ['u' => $userid, 'c' => $userid, 'p' => $userid],
                    'timecreated'
                );
                foreach ($tasks as $t) {
                    $data['myplan'][] = ['task' => $t->title, 'status' => $t->status,
                        'yours' => transform::yesno((int) $t->userid === $userid),
                        'due' => $t->duedate ? transform::datetime($t->duedate) : '',
                        'added' => transform::datetime($t->timecreated)];
                }
                foreach ($DB->get_records('local_chronifycompliance_ailog', ['userid' => $userid], 'timecreated') as $a) {
                    $data['askchronify'][] = ['question' => $a->question, 'tools' => (string) $a->toolnames,
                        'tokens' => (int) $a->tokensin + (int) $a->tokensout, 'namessent' => transform::yesno($a->names),
                        'time' => transform::datetime($a->timecreated)];
                }
                foreach ($DB->get_records('local_chronifycompliance_contact', ['userid' => $userid], 'timecreated') as $c) {
                    $data['contacted'][] = ['course' => (int) $c->courseid, 'when' => transform::datetime($c->timecreated)];
                }
                foreach ($DB->get_records('local_chronifycompliance_seqin', ['userid' => $userid], 'timejoined') as $s) {
                    $data['nudges'][] = ['sequence' => $s->seqkey, 'course' => (int) $s->courseid, 'step' => (int) $s->step,
                        'joined' => transform::datetime($s->timejoined),
                        'left' => $s->timestopped ? transform::datetime($s->timestopped) : null, 'reason' => (string) $s->reason];
                }
                $hours = $DB->get_record('local_chronifycompliance_activehour', ['userid' => $userid]);
                if ($hours) {
                    $data['usuallyactive'] = ['countsbyhourofweek' => $hours->counts,
                        'usualhour' => (int) $hours->usualhour >= 0 ? (int) $hours->usualhour : null];
                }
                foreach ($DB->get_records('local_chronifycompliance_timesess', ['userid' => $userid], 'timestart') as $t) {
                    $data['sessions'][] = ['start' => transform::datetime($t->timestart), 'end' => transform::datetime($t->timeend),
                        'activeseconds' => (int) $t->seconds];
                }
                $aiactions = $DB->get_records('local_chronifycompliance_aiact', ['userid' => $userid], 'timecreated');
                foreach ($aiactions as $a) {
                    $data['aiactions'][] = ['action' => $a->action, 'provider' => $a->provider,
                        'succeeded' => transform::yesno($a->success), 'tokens' => (int) $a->tokens,
                        'time' => transform::datetime($a->timecreated)];
                }
                foreach ($DB->get_records('local_chronifycompliance_odue', ['userid' => $userid]) as $o) {
                    $data['requiredtraining'][] = ['name' => $o->name, 'kind' => $o->kind, 'due' => transform::datetime($o->due),
                        'completed' => $o->timecompleted ? transform::datetime($o->timecompleted) : null,
                        'progress' => (int) $o->progress >= 0 ? (int) $o->progress : null];
                }
                foreach ($DB->get_records('local_chronifycompliance_bissue', ['userid' => $userid]) as $b) {
                    $data['badges'][] = ['badge' => (int) $b->badgeid, 'earned' => transform::datetime($b->dateissued)];
                }
                foreach ($DB->get_records('local_chronifycompliance_ucomp', ['userid' => $userid]) as $u) {
                    $data['competencies'][] = ['competency' => (int) $u->competencyid, 'state' => (int) $u->state];
                }
            }
            foreach (self::STAFF_TABLES as $table => $fields) {
                foreach ($fields as $field) {
                    $count = $DB->count_records($table, [$field => $userid, 'courseid' => $courseid]);
                    if ($count) {
                        $data['gradedbyyou'][] = ['records' => substr($table, strlen('local_chronifycompliance_')),
                            'count' => $count];
                    }
                }
            }
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                $people = $DB->get_records(
                    'local_chronifycompliance_people',
                    ['userid' => $userid],
                    'pass DESC',
                    'id, pass, timecreated, lastaccess, courses',
                    0,
                    1
                );
                foreach ($people as $person) {
                    $data['account'] = [
                        'timecreated' => transform::datetime($person->timecreated),
                        'lastaccess' => $person->lastaccess ? transform::datetime($person->lastaccess) : null,
                        'courses' => (int) $person->courses,
                    ];
                    $fields = $DB->get_records(
                        'local_chronifycompliance_userfield',
                        ['userid' => $userid, 'pass' => $person->pass],
                        'field',
                        'id, field, value'
                    );
                    foreach ($fields as $field) {
                        $data['profilefields'][] = ['field' => $field->field, 'value' => $field->value];
                    }
                }
                $templates = $DB->get_records('local_chronifycompliance_template', ['userid' => $userid], 'report, name');
                foreach ($templates as $template) {
                    $data['templates'][] = [
                        'report' => $template->report,
                        'name' => $template->name,
                        'filters' => $template->filters,
                        'timecreated' => transform::datetime($template->timecreated),
                    ];
                }
                foreach ($DB->get_records('local_chronifycompliance_dash', ['userid' => $userid], 'name') as $dash) {
                    $data['dashboards'][] = [
                        'name' => $dash->name,
                        'items' => $dash->items,
                        'schedule' => $dash->schedule,
                        'timecreated' => transform::datetime($dash->timecreated),
                    ];
                }
            }

            $findings = $DB->get_records(
                'local_chronifycompliance_finding',
                ['courseid' => $courseid, 'ignoredby' => $userid],
                'id',
                'id, checkid, cmid, ignorereason, timeignored'
            );
            foreach ($findings as $finding) {
                $data['ignored'][] = [
                    'check' => $finding->checkid,
                    'cmid' => $finding->cmid,
                    'reason' => $finding->ignorereason,
                    'timeignored' => transform::datetime($finding->timeignored),
                ];
            }

            $logs = $DB->get_records_select(
                'local_chronifycompliance_fixlog',
                'courseid = :courseid AND (userid = :userid OR undoneby = :userid2)',
                ['courseid' => $courseid, 'userid' => $userid, 'userid2' => $userid],
                'id'
            );
            foreach ($logs as $log) {
                $data['fixes'][] = [
                    'check' => $log->checkid,
                    'fixtype' => $log->fixtype,
                    'cmid' => $log->cmid,
                    'appliedbyyou' => transform::yesno($log->userid == $userid),
                    'timecreated' => transform::datetime($log->timecreated),
                    'undonebyyou' => transform::yesno($log->undoneby == $userid),
                    'timeundone' => $log->timeundone ? transform::datetime($log->timeundone) : null,
                ];
            }

            $changes = $DB->get_records(
                'local_chronifycompliance_cchange',
                ['courseid' => $courseid, 'userid' => $userid],
                'id',
                'id, target, action, name, timecreated'
            );
            foreach ($changes as $change) {
                $data['coursechanges'][] = [
                    'what' => $change->target . ' ' . $change->action,
                    'name' => $change->name,
                    'timecreated' => transform::datetime($change->timecreated),
                ];
            }

            $requests = $DB->get_records(
                'local_chronifycompliance_expert',
                ['courseid' => $courseid, 'userid' => $userid],
                'id',
                'id, checkid, team, timecreated'
            );
            foreach ($requests as $request) {
                $data['expertrequests'][] = [
                    'check' => $request->checkid,
                    'team' => \local_chronifycompliance\fixhelp\expert::name((string) $request->team),
                    'timecreated' => transform::datetime($request->timecreated),
                ];
            }

            $checks = $DB->get_records(
                'local_chronifycompliance_linkcheck',
                ['courseid' => $courseid, 'requestedby' => $userid],
                'id',
                'id, status, timecreated'
            );
            foreach ($checks as $check) {
                $data['linkchecks'][] = [
                    'status' => $check->status,
                    'timecreated' => transform::datetime($check->timecreated),
                ];
            }

            $tables = self::COURSE_TABLES;
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                $scans = $DB->get_records(
                    'local_chronifycompliance_scan',
                    ['startedby' => $userid],
                    'id',
                    'id, type, status, timestarted'
                );
                foreach ($scans as $scan) {
                    $data['scans'][] = [
                        'type' => $scan->type,
                        'status' => $scan->status,
                        'timestarted' => transform::datetime($scan->timestarted),
                    ];
                }
                $tables += self::SITE_TABLES;
                foreach ($DB->get_records(self::NOTIFY_TABLE, ['userid' => $userid], 'timefirst') as $n) {
                    $data['notifications'][] = ['notification' => $n->notification, 'about' => $n->problemkey,
                        'times' => (int) $n->times, 'first' => transform::datetime($n->timefirst),
                        'last' => transform::datetime($n->timelast)];
                }
                $reviews = $DB->get_records(
                    'local_chronifycompliance_fwreview',
                    ['userid' => $userid],
                    'id',
                    'id, framework, revision, name, role, note, timecreated'
                );
                foreach ($reviews as $review) {
                    $data['frameworkreviews'][] = [
                        'framework' => $review->framework,
                        'revision' => $review->revision,
                        'name' => $review->name,
                        'role' => $review->role,
                        'note' => $review->note,
                        'timecreated' => transform::datetime($review->timecreated),
                    ];
                }
            }
            foreach ($tables as $table => $fields) {
                if (!in_array('usermodified', $fields, true)) {
                    continue;
                }
                $params = ['usermodified' => $userid];
                if (isset(self::COURSE_TABLES[$table])) {
                    $params['courseid'] = $courseid;
                }
                $count = $DB->count_records($table, $params);
                if ($count) {
                    $data['changed'][] = ['records' => substr($table, strlen('local_chronifycompliance_')), 'count' => $count];
                }
            }

            $data = array_filter($data);
            if ($data) {
                writer::with_context($context)->export_data($subcontext, (object) $data);
            }
        }
    }

    /**
     * Anonymize all user references in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        $courseid = self::get_courseid($context);
        if ($courseid !== null) {
            self::anonymize($courseid, null, $context->contextlevel == CONTEXT_SYSTEM);
        }
    }

    /**
     * Anonymize the references to one user in the approved contexts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $courseid = self::get_courseid($context);
            if ($courseid !== null) {
                self::anonymize($courseid, [$userid], $context->contextlevel == CONTEXT_SYSTEM);
            }
        }
    }

    /**
     * Anonymize the references to several users in one context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        $courseid = self::get_courseid($context);
        if ($courseid !== null && $userlist->get_userids()) {
            self::anonymize($courseid, $userlist->get_userids(), $context->contextlevel == CONTEXT_SYSTEM);
        }
    }

    /**
     * Course id stored for a context: the course for course contexts, the site for the system context.
     *
     * @param \context $context
     * @return int|null Null when the plugin stores nothing for this context level.
     */
    private static function get_courseid(\context $context): ?int {
        if ($context->contextlevel == CONTEXT_COURSE) {
            return (int) $context->instanceid;
        }
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            return (int) SITEID;
        }
        return null;
    }

    /**
     * Replace user ids by 0, and delete the learner activity rows.
     *
     * @param int $courseid Course (or site) whose rows are affected.
     * @param int[]|null $userids Only these users, null for everyone.
     * @param bool $includesite Also anonymize the site-wide tables (system context).
     */
    private static function anonymize(int $courseid, ?array $userids, bool $includesite): void {
        global $DB;
        // Activity rows are about the learner: delete them instead of anonymizing.
        foreach (self::ACTIVITY_TABLES as $table) {
            $where = 'courseid = :courseid';
            $params = ['courseid' => $courseid];
            if ($userids !== null) {
                [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
                $where .= " AND userid {$insql}";
                $params += $inparams;
            }
            $DB->delete_records_select($table, $where, $params);
        }
        if ($includesite) {
            foreach (self::PERSON_TABLES as $table) {
                if ($userids === null) {
                    $DB->delete_records($table);
                } else {
                    [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
                    $DB->delete_records_select($table, "userid {$insql}", $inparams);
                }
            }
            if ($userids !== null) {
                // Tasks about the person go; tasks they added for others stay, without their name.
                [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
                $DB->delete_records_select('local_chronifycompliance_aitask', "personid {$insql}", $inparams);
                $DB->set_field_select('local_chronifycompliance_aitask', 'createdby', 0, "createdby {$insql}", $inparams);
            }
            // Keep what change notifications saw (user id 0), so they do not tell everything again.
            if ($userids === null) {
                $DB->delete_records_select(self::NOTIFY_TABLE, 'userid > 0');
            } else {
                [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
                $DB->delete_records_select(self::NOTIFY_TABLE, "userid {$insql}", $inparams);
            }
        }
        foreach (self::STAFF_TABLES as $table => $fields) {
            foreach ($fields as $field) {
                $where = "{$field} > 0 AND courseid = :courseid";
                $params = ['courseid' => $courseid];
                if ($userids !== null) {
                    [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
                    $where .= " AND {$field} {$insql}";
                    $params += $inparams;
                }
                $DB->set_field_select($table, $field, 0, $where, $params);
            }
        }
        $tables = self::COURSE_TABLES + ($includesite ? self::SITE_TABLES : []);
        foreach ($tables as $table => $fields) {
            foreach ($fields as $field) {
                $where = "{$field} > 0";
                $params = [];
                if (isset(self::COURSE_TABLES[$table])) {
                    $where .= ' AND courseid = :courseid';
                    $params['courseid'] = $courseid;
                }
                if ($userids !== null) {
                    [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
                    $where .= " AND {$field} {$insql}";
                    $params += $inparams;
                }
                $DB->set_field_select($table, $field, 0, $where, $params);
            }
        }
    }
}
