<?php

namespace App\Utils;

use Illuminate\Support\Facades\DB;

/**
 * PosInnova: the log of who opened which patient's file (App\Http\Middleware\LogPatientAccess).
 * One line per person, patient and record opened; the same again within 10 minutes is not written twice.
 * Read on the patient's file ("Who opened this file") and in Clinic reports › File access.
 */
class PatientAccessLog
{
    /** route => what was opened (the record is the route's first parameter). */
    const ROUTES = [
        'patients/{patient}' => 'file',
        'visits/{visit}' => 'visit',
        'consultations/{id}' => 'consultation',
        'consultations/{id}/results' => 'results',
        'consultations/{id}/prescription' => 'prescription',
        'consultations/{id}/report' => 'report',
        'lab-requests/{lab_request}' => 'lab',
        'lab-requests/{id}/print' => 'lab_print',
        'imaging-requests/{imaging_request}' => 'imaging',
        'admissions/{admission}' => 'admission',
        'admissions/{id}/bill' => 'bill',
        'antenatal/{antenatal}' => 'antenatal',
        'deliveries/{delivery}' => 'delivery',
        'clinic/documents/{id}' => 'document',
    ];

    /** what => [table, patient column] */
    const SOURCES = [
        'visit' => ['visits', 'contact_id'], 'consultation' => ['consultations', 'contact_id'], 'results' => ['consultations', 'contact_id'],
        'prescription' => ['consultations', 'contact_id'], 'report' => ['consultations', 'contact_id'], 'lab' => ['lab_requests', 'contact_id'],
        'lab_print' => ['lab_requests', 'contact_id'], 'imaging' => ['imaging_requests', 'contact_id'], 'admission' => ['admissions', 'contact_id'],
        'bill' => ['admissions', 'contact_id'], 'antenatal' => ['antenatal_records', 'contact_id'], 'delivery' => ['delivery_records', 'mother_contact_id'],
        'document' => ['clinic_documents', 'contact_id'],
    ];

    const REPEAT_MINUTES = 10;

    public static function record($area, $id, $request = null)
    {
        $business_id = (int) session('user.business_id');
        $user_id = (int) auth()->id();
        if (! $business_id || ! $user_id || ! is_numeric($id)) {
            return false;
        }
        if ($area === 'file') {
            $contact_id = DB::table('contacts')->where('business_id', $business_id)->where('id', (int) $id)->value('id');
        } else {
            [$table, $col] = self::SOURCES[$area];
            $contact_id = DB::table($table)->where('business_id', $business_id)->where('id', (int) $id)->value($col);
        }
        if (! $contact_id) {
            return false;
        }
        $subject = $area === 'file' ? null : (int) $id;
        $recent = DB::table('patient_access_logs')->where('business_id', $business_id)->where('user_id', $user_id)->where('contact_id', $contact_id)
            ->where('area', $area)->where('subject_id', $subject)->where('created_at', '>=', now()->subMinutes(self::REPEAT_MINUTES))->exists();
        if ($recent) {
            return false;
        }
        DB::table('patient_access_logs')->insert([
            'business_id' => $business_id, 'contact_id' => $contact_id, 'user_id' => $user_id, 'area' => $area, 'subject_id' => $subject,
            'ip' => $request ? mb_substr((string) $request->ip(), 0, 45) : null, 'created_at' => now(),
        ]);

        return true;
    }

    /** May this user read the log? */
    public static function canRead($user)
    {
        return $user && ($user->can('patient_access.view') || $user->hasRole('Admin#'.session('user.business_id')));
    }

    /** The last openings of one patient's file. */
    public static function forPatient($business_id, $contact_id, $limit = 50)
    {
        return DB::table('patient_access_logs as l')->leftJoin('users as u', 'u.id', '=', 'l.user_id')
            ->where('l.business_id', $business_id)->where('l.contact_id', $contact_id)->orderByDesc('l.id')->limit($limit)
            ->select('l.*', 'u.surname', 'u.first_name', 'u.last_name', 'u.username')->get();
    }

    /** A link to the record opened, when there is one. */
    public static function url($area, $subject_id, $contact_id)
    {
        $map = [
            'file' => 'patients/'.$contact_id, 'visit' => 'visits/'.$subject_id, 'consultation' => 'consultations/'.$subject_id, 'results' => 'consultations/'.$subject_id,
            'prescription' => 'consultations/'.$subject_id, 'report' => 'consultations/'.$subject_id, 'lab' => 'lab-requests/'.$subject_id, 'lab_print' => 'lab-requests/'.$subject_id,
            'imaging' => 'imaging-requests/'.$subject_id, 'admission' => 'admissions/'.$subject_id, 'bill' => 'admissions/'.$subject_id,
            'antenatal' => 'antenatal/'.$subject_id, 'delivery' => 'deliveries/'.$subject_id, 'document' => 'clinic/documents/'.$subject_id,
        ];

        return isset($map[$area]) ? url($map[$area]) : null;
    }

    /** Outside the usual working hours (before 7:00, from 20:00)? */
    public static function offHours($at)
    {
        $h = (int) \Carbon::parse($at)->format('G');

        return $h < 7 || $h >= 20;
    }
}
