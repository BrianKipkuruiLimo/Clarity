<?php

declare(strict_types=1);

// Gallery publication consent wording (D-041).
// DRAFT: awaiting owner approval and, ideally, a check against Kenya's Data Protection Act 2019.
// When the wording changes, change the version too. Every consent record stores the exact text
// and version the client agreed to, so earlier consents stay accurate.
return [
    'version' => 'v1-draft',
    // {company_clause} is replaced with one of the two clauses below.
    'text' => 'I permit {studio} to display the selected images and description of this project in its public online portfolio {company_clause}. I can withdraw this permission at any time from my account, and the project will then be removed from the gallery.',
    'with_company_name' => 'with our company name',
    'without_company_name' => 'without our company name',
];
