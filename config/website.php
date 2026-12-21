<?php

/*
| Defaults for the public hotel websites. Each hotel's own details (name,
| contact e-mail, phone, lodge) come from its organization and its Website
| management settings; nothing here is specific to one hotel.
*/
return [
    // Last-resort address for hotel enquiries when a hotel has set no contact
    // e-mail (Website management) and its organization has none either.
    'email' => env('WEBSITE_CONTACT_EMAIL'),
    'currency' => env('WEBSITE_CURRENCY', 'TZS'),
];
