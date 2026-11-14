<?php

/*
 * Plain-English validation messages, shown under each field and in the list at the top
 * of a form. Only these override Laravel's own; every other message stays the default.
 */
return [
    'accepted' => 'Please tick :attribute.',
    'array' => 'The :attribute was not filled in correctly. Please fill it in again.',
    'boolean' => 'Please choose Yes or No for :attribute.',
    'confirmed' => 'The two :attribute entries do not match. Please type exactly the same in both boxes.',
    'current_password' => 'That is not your current password. Please type the password you sign in with.',
    'date' => 'The :attribute is not a real date. Please pick it from the calendar.',
    'after' => 'The :attribute must be after :date.',
    'after_or_equal' => 'The :attribute cannot be before :date.',
    'before' => 'The :attribute must be before :date. Please check the year.',
    'before_or_equal' => 'The :attribute cannot be after :date. Please check the date.',
    'digits' => 'The :attribute must be exactly :digits digits (numbers only, no letters or symbols). Please check that no digit is missing or extra.',
    'digits_between' => 'The :attribute must be :min to :max digits (numbers only).',
    'email' => 'The :attribute does not look like an email address. It should look like name@example.com.',
    'enum' => 'Please choose one of the options for :attribute.',
    'exists' => 'The :attribute you chose could not be found (it may have been removed). Please choose it again.',
    'file' => 'Please attach a file for :attribute.',
    'image' => 'The :attribute must be a photo (JPG, PNG or WebP).',
    'in' => 'Please choose one of the options for :attribute.',
    'integer' => 'The :attribute must be a whole number.',
    'max' => [
        'array' => 'You can add at most :max for :attribute.',
        'file' => 'The :attribute file is too big. It must be :max KB or smaller: try a smaller scan or photo.',
        'numeric' => 'The :attribute cannot be more than :max.',
        'string' => 'The :attribute is too long. It can be at most :max characters.',
    ],
    'mimes' => 'The :attribute must be one of these file types: :values. Other kinds of files cannot be attached.',
    'min' => [
        'array' => 'Please add at least :min for :attribute.',
        'file' => 'The :attribute file is too small to be read. Please attach it again.',
        'numeric' => 'The :attribute cannot be less than :min.',
        'string' => 'The :attribute is too short. It needs at least :min characters.',
    ],
    'numeric' => 'The :attribute must be a number (digits only, no letters, commas or symbols).',
    'regex' => 'The :attribute is not written the right way. Please check it.',
    'required' => 'Please fill in the :attribute.',
    'required_if' => 'Please fill in the :attribute (it is needed because of what you chose for :other).',
    'required_with' => 'Please fill in the :attribute as well.',
    'required_without' => 'Please fill in the :attribute.',
    'size' => [
        'string' => 'The :attribute must be exactly :size characters.',
    ],
    'string' => 'The :attribute must be text.',
    'unique' => 'This :attribute is already used for someone else in the HRMS. Please check it.',
    'uploaded' => 'The :attribute could not be uploaded. It may be too big, or the internet connection dropped. Please attach it again.',
    'uuid' => 'The :attribute is not valid. Please open the form again.',
];
