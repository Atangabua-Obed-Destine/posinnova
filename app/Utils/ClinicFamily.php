<?php

namespace App\Utils;

use App\Contact;

/**
 * Patients reached through someone else. A patient's mobile is "the number we
 * reach"; patient_details.contact_person_name/_relationship say who answers it
 * when that is not the patient (a mother for her child, a son for his father, a
 * carer). Empty = the patient's own number.
 *
 * All patients on one number form a "family": the WhatsApp bot asks which of
 * them an appointment is for, a reminder for a child greets the parent
 * ("Jane (for Tom)"), and a parent's answer counts for the child. Reception
 * chooses the right family member when approving an online request.
 */
class ClinicFamily
{
    /** The contact person is the patient's … (10 rows: fits one WhatsApp list). */
    const RELATIONSHIPS = ['mother', 'father', 'guardian', 'grandparent', 'son', 'daughter', 'spouse', 'sibling', 'carer', 'other'];

    /** A known key, or the typed text (short), or null. */
    public static function cleanRelationship($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return in_array($value, self::RELATIONSHIPS, true) ? $value : mb_substr($value, 0, 50);
    }

    /** "mother" → "Mother" / "Mère"; a typed value as it is. */
    public static function relationshipLabel($value, $lang = null)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        return in_array($value, self::RELATIONSHIPS, true) ? __('clinic.rel_'.$value, [], $lang) : $value;
    }

    /** [key => label] for a select. */
    public static function relationshipChoices($lang = null)
    {
        $out = [];
        foreach (self::RELATIONSHIPS as $r) {
            $out[$r] = __('clinic.rel_'.$r, [], $lang);
        }

        return $out;
    }

    /** Is this patient reached through someone else? */
    public static function hasContactPerson($contact)
    {
        return trim((string) optional(optional($contact)->patientDetails)->contact_person_name) !== '';
    }

    /** "Jane Ngu (Mother)", or null when the number is the patient's own. */
    public static function contactLine($contact, $lang = null)
    {
        $pd = optional($contact)->patientDetails;

        return $pd ? self::line($pd->contact_person_name, $pd->contact_person_relationship, $lang) : null;
    }

    /** "Jane Ngu (Mother)" from a name and a relationship, or null without a name. */
    public static function line($name, $relationship, $lang = null)
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }
        $rel = self::relationshipLabel($relationship, $lang);

        return $rel !== '' ? $name.' ('.$rel.')' : $name;
    }

    /** First word of a name ("Jane Ngu" → "Jane"). */
    public static function firstName($name)
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name));

        return $name === '' ? '' : explode(' ', $name)[0];
    }

    /**
     * Who a message greets: the patient, or the contact person for the patient
     * ("Jane (for Tom)"). Used as {{1}} of the Meta templates ("Hello {{1}}, …").
     */
    public static function greetingName($contact, $lang = null)
    {
        $patient = optional($contact)->first_name ?: optional($contact)->name;
        $pd = optional($contact)->patientDetails;
        $cp = $pd ? self::firstName($pd->contact_person_name) : '';
        if ($cp === '') {
            return (string) $patient;
        }

        return __('clinic.cp_greet_for', ['contact' => $cp, 'patient' => self::firstName($patient) ?: $patient], $lang);
    }

    /** Patients reached on a phone number, typed any way ("677 11 10 01", "+237…"). */
    public static function members($business_id, $phone)
    {
        $wa = ClinicWhatsApp::waNumber($business_id, $phone);

        return $wa ? ClinicWhatsApp::patientsByNumber($business_id, $wa) : collect();
    }

    /** Lower case, no accents, single spaces. */
    public static function fold($text)
    {
        return ClinicDoctors::fold(str_replace(['-', "'", '’', '.'], ' ', (string) $text));
    }

    /**
     * The family member a typed name means, or null. The same full name; else
     * every typed word is in one member's name ("Tom" → "Tom Ngu") and only one
     * member fits. Never a guess between two.
     */
    public static function match($members, $name)
    {
        $want = self::fold($name);
        if ($want === '' || ! $members || count($members) === 0) {
            return null;
        }
        foreach ($members as $m) {
            if (self::fold($m->name) === $want) {
                return $m;
            }
        }
        $words = array_filter(explode(' ', $want));
        $fits = collect($members)->filter(function ($m) use ($words) {
            $have = explode(' ', self::fold($m->name));

            return ! array_diff($words, $have);
        })->values();

        return $fits->count() === 1 ? $fits->first() : null;
    }

    /** The member who answers the number himself (no contact person), if any. */
    public static function self($members)
    {
        return collect($members)->first(fn ($m) => ! self::hasContactPerson($m));
    }

    /** The name of whoever answers this number, if known: the self member, else a contact person's. */
    public static function senderName($members)
    {
        $self = self::self($members);
        if ($self) {
            return $self->name;
        }
        $with = collect($members)->first(fn ($m) => self::hasContactPerson($m));

        return $with ? $with->patientDetails->contact_person_name : null;
    }

    /** Short label of a member for a list: "Tom Ngu · Mother: Jane" / "Jane Ngu". */
    public static function memberLabel($contact, $lang = null)
    {
        $line = self::contactLine($contact, $lang);

        return $line ? $contact->name.' · '.__('clinic.cp_via', ['line' => $line], $lang) : $contact->name;
    }

    /** One member as JSON for the review window. */
    public static function memberRow($contact, $lang = null)
    {
        $pd = $contact->patientDetails;

        return [
            'id' => (int) $contact->id,
            'name' => $contact->name,
            'file' => optional($pd)->file_number,
            'age' => optional($pd)->date_of_birth ? $pd->date_of_birth->age : null,
            'contact' => self::contactLine($contact, $lang),
        ];
    }
}
