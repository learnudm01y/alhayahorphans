<?php

return [
    'connection' => 'database',
    'queue' => 'documents',
    'python_binary' => env('DOCUMENT_ENHANCEMENT_PYTHON', 'python3'),
    'tesseract_binary' => env('DOCUMENT_ENHANCEMENT_TESSERACT', 'tesseract'),
    // "conservative" is the behaviour the site has always shipped. "scanner" additionally flattens a
    // curved page and renders the sheet like a flatbed scanner, which is stronger and can lighten a
    // shaded block that a photo would rather keep. The service ignores any other value.
    'profile' => env('DOCUMENT_ENHANCEMENT_PROFILE', 'conservative'),
    // "off" keeps the sheet detection purely heuristic, as it has always been. "auto" additionally
    // asks the DocQuadNet corner network for a page quad when both edge passes decline, which needs
    // ncnn in the enhancement interpreter and the pinned blobs under storage/app/models/docquad;
    // without either it declines on its own. A learned quad is used only when the band just outside
    // it stops reading as paper, so a printed inner frame can never cut a letterhead or a stamp.
    // The service ignores any other value.
    'quad' => env('DOCUMENT_ENHANCEMENT_QUAD', 'off'),
];
