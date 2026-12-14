<?php

declare(strict_types=1);

/*
| The feedback catalogue, keyed by FeedbackKey. Based on the maintained zxcvbn-ts `en`
| language pack rather than on any engine's own prose, so the wording survives an engine
| swap and can be translated.
|
| Every key the enum defines has an entry, including ones the default engine cannot
| currently produce, so a future scorer cannot leak an untranslated key into a form.
*/

return [

    'warning' => [
        'straightRow'       => 'Straight rows of keys on your keyboard are easy to guess.',
        'keyPattern'        => 'Short keyboard patterns are easy to guess.',
        'simpleRepeat'      => 'Repeated characters like "aaa" are easy to guess.',
        'extendedRepeat'    => 'Repeated patterns like "abcabcabc" are barely harder to guess than "abc".',
        'sequences'         => 'Sequences like "abc" or "6543" are easy to guess.',
        'recentYears'       => 'Recent years are easy to guess.',
        'dates'             => 'Dates are often easy to guess.',
        'topTen'            => 'This is one of the ten most common passwords.',
        'topHundred'        => 'This is one of the hundred most common passwords.',
        'common'            => 'This is a very common password.',
        'similarToCommon'   => 'This is similar to a very common password.',
        'wordByItself'      => 'A single word on its own is easy to guess.',
        'namesByThemselves' => 'Names and surnames on their own are easy to guess.',
        'commonNames'       => 'Common names and surnames are easy to guess.',
        'userInputs'        => 'This is too close to your own details.',
    ],

    'suggestion' => [
        'l33t'                  => 'Predictable substitutions like "@" for "a" do not help much.',
        'reverseWords'          => 'Reversed words are not much harder to guess.',
        'allUppercase'          => 'All capitals is almost as easy to guess as all lowercase.',
        'capitalization'        => 'Capitalising the first letter does not help much.',
        'dates'                 => 'Avoid dates and years connected to you.',
        'recentYears'           => 'Avoid recent years.',
        'associatedYears'       => 'Avoid years connected to you.',
        'sequences'             => 'Avoid sequences.',
        'repeated'              => 'Avoid repeated words and characters.',
        'longerKeyboardPattern' => 'Use a longer keyboard pattern, with more changes of direction.',
        'anotherWord'           => 'Add another word or two. Uncommon words are better.',
        'useWords'              => 'Use a few unrelated words, and avoid common phrases.',
        'noNeed'                => 'No need for symbols, digits or capitals to make a strong password.',
    ],

];
