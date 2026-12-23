<?php

return [
    'token_missing' => 'BGG_APPLICATION_TOKEN is not configured (BoardGameGeek requires a registered application token; see https://boardgamegeek.com/using_the_xml_api).',
    'unreachable' => "Couldn't reach BoardGameGeek.",
    'unexpected_response' => 'Unexpected response from BoardGameGeek.',
    'user_not_found' => 'BoardGameGeek user not found.',
    'game_not_found' => 'No game with that id was found on BoardGameGeek.',
    'csv_too_many_rows' => 'The file has too many rows (the maximum is :max).',
    'csv_invalid_format' => "This file doesn't look like a BoardGameGeek collection export (missing expected columns).",
    'csv_expansion_not_linked' => 'The expansion ":name" was imported, but could not be linked to its base game (it is not in this same file).',
    'csv_expansion_not_linked_with_base_name' => 'The expansion ":name" was imported, but could not be linked to its base game ":base_name" (it is not in this same file).',
    'import_already_running' => 'You already have a plays import running. Wait for it to finish.',
    'import_busy' => 'Several imports are running right now. Try again in a few minutes.',
];
