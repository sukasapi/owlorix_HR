<?php

return [
    'groups' => [
        'person' => 'Person', 'internship' => 'Internship', 'assessment' => 'Scores', 'studio' => 'Studio',
        'document' => 'Document', 'signer' => 'Signer', 'manual' => 'Typed when issuing',
    ],
    'person' => [
        'name' => 'Full name', 'nickname' => 'Nickname', 'honorific' => 'Mr. or Ms.',
        'employee_code' => 'Employee code', 'job_title' => 'Job title', 'team' => 'Team',
        'birth_place_date' => 'Place and date of birth', 'address' => 'Address', 'email' => 'Email', 'phone' => 'Phone',
    ],
    'internship' => [
        'institution' => 'Campus or school', 'sender_institution' => 'Sending institution', 'program' => 'Study program', 'student_number' => 'Student number',
        'division' => 'Division', 'starts_on' => 'Start date', 'ends_on' => 'End date', 'period' => 'Period',
        'duration' => 'Length', 'mentor_name' => 'Studio mentor', 'mentor_title' => 'Mentor job title',
        'school_supervisor' => 'Campus supervisor', 'request_letter_number' => 'Campus letter number',
    ],
    'assessment' => ['average' => 'Average score', 'grade' => 'Grade'],
    'studio' => [
        'legal_name' => 'Legal name', 'name' => 'Studio name', 'address' => 'Address', 'city' => 'City',
        'phone' => 'Phone', 'email' => 'Email', 'website' => 'Website',
    ],
    'document' => ['number' => 'Letter number', 'title' => 'Document name', 'issued_on' => 'Issue date', 'city_date' => 'City and date'],
    'signer' => ['name' => 'Signer name', 'title' => 'Signer job title'],
];
