# Passphrases

Diceware generation from the bundled EFF large wordlist, and what the entropy figure includes.

```php
use Simtabi\Laranail\Password\Facades\Password;

Password::passphrase()->words(6)->separator('-')->generate();
// "cranium-shabby-swirl-remorse-pouch-unloved"
```

## The builder

| Method | Effect |
|---|---|
| `words(int)` | 4 to 64 words |
| `separator(string)` | up to 8 characters |
| `capitalize()` | capitalise the first word |
| `appendNumber()` | append one digit |
| `entropyBits()` | the strength of the shape, before generating |
| `generate()` / `generateMany(int)` | |

Immutable, like the password builder: every method returns a new instance.

## The word list

The bundled list is the EFF large wordlist — 7,776 words, one per five dice rolls, 12.92 bits
each. It ships with the package under CC-BY, and the loader asserts the exact count rather than
a minimum, because a truncated or mis-parsed file still produces passphrases, just weaker ones:
at 1,000 words a six-word phrase carries 59.8 bits instead of 77.5.

A list under 1,024 words is refused outright. Ten bits a word is the floor at which generating a
passphrase is worth doing; a 200-word list reads as working and produces phrases a wordlist
attack finishes.

Replace it by binding your own:

```php
use Simtabi\Laranail\Password\Domain\ValueObjects\WordList;

$this->app->singleton(WordList::class, fn (): WordList => WordList::fromFile('/path/to/list.txt'));
```

`fromFile()` normalises line endings and takes the last tab-separated field of each line, so a
diceware file with its roll numbers in the first column loads as-is. Duplicates are removed, so
the bits-per-word figure is what it claims — a duplicated word is drawn twice as often, and a
figure computed from the raw line count overstates the result.

**Four entries contain a hyphen**: `drop-down`, `felt-tip`, `t-shirt`, `yo-yo`. So do not split
a generated phrase on the default separator to recover its words — occasionally you will see one
word too many. The separator is configurable precisely so a caller who needs to split can pick
one that cannot occur.

## Entropy

```php
Password::passphrase()->words(6)->entropyBits();   // 77.5
```

Words times bits per word, and nothing else. Two options are deliberately excluded from the
figure:

- **`capitalize()`** adds no entropy against an attacker who knows the shape, which is the only
  attacker the figure is about.
- **`appendNumber()`** adds ten guesses, which an attacker makes for free once the shape is
  known. Counting it would overstate exactly the option people reach for to feel safer.

Four words is the floor. Three from this list is 38.8 bits, inside reach of an offline attack on
a fast hash — and a builder that accepts `->words(1)` hands out a dictionary word and calls it a
passphrase.

## Scoring

A passphrase is not scored during generation. The zxcvbn engine penalises dictionary words, and
a diceware phrase is dictionary words by construction — its strength comes from the number of
them, which the engine's matchers cannot see. Asking `StrongPassword` to accept one means
lowering the score floor for every password, which is the wrong trade. Validate a passphrase on
length and let `entropyBits()` be the figure you reason with.

---
[← Docs index](../../README.md#documentation)
