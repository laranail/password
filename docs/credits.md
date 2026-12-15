# Credits

The third-party work this package builds on, and what was taken from each.

## The scoring engine

- [`bjeavons/zxcvbn-php`](https://github.com/bjeavons/zxcvbn-php) (MIT) — the PHP port of
  zxcvbn that the default scorer wraps. Its bundled frequency lists and matchers do the actual
  estimation; this package contributes the contract, the key-based feedback pipeline, and the
  Laravel surfaces.
- [zxcvbn](https://github.com/dropbox/zxcvbn) (MIT, Dropbox) — the original algorithm and the
  research behind it (Wheeler, USENIX Security 2016).
- The `FeedbackKey` vocabulary follows the maintained
  [`zxcvbn-ts`](https://github.com/zxcvbn-ts/zxcvbn) `en` language pack's key set, because a
  key set is a stable basis to translate against and prose is not.

## The passphrase wordlist

- [EFF's large wordlist for random passphrases](https://www.eff.org/deeplinks/2018/08/dice-roll-your-passwords)
  — `eff_large_wordlist.txt`, © Electronic Frontier Foundation, licensed
  [CC-BY 3.0 US](https://creativecommons.org/licenses/by/3.0/us/).

  Bundled at `resources/data/eff-large-wordlist.txt`, with this notice beside it as
  `resources/data/eff-large-wordlist.LICENSE` so it travels with the dist archive. **Modified**: the dice-roll index column
  was stripped; the 7,776 words themselves are unchanged. The loader also accepts the
  unmodified tab-separated form, so the file as the EFF publishes it works without editing.

  The words were chosen by the EFF for memorability and edit distance. 7,776 is 6^5 — one word
  per five dice rolls — which is where the figure of about 12.9 bits per word comes from.

## Prior art

Studied, not copied. No code was taken from any of these.

- [`ziming/laravel-zxcvbn`](https://github.com/ziming/laravel-zxcvbn) — the closest existing
  Laravel wrapper for the scorer.
- [`imanghafoori1/laravel-password-history`](https://github.com/imanghafoori1/laravel-password-history)
  and [`vanthao03596/laravel-password-history`](https://github.com/vanthao03596/laravel-password-history)
  — the niche's existing history packages. The pattern they share, a loop of `Hash::check()`
  over the last N hashes, is the domain's only correct shape: a per-hash salt makes a
  `WHERE`-equality impossible.
- The archived `enekia` stack (Simtabi's own code) established the shape of both halves — the
  translated suggestion catalogue, and the model/trait/prune-command arrangement — and is
  redesigned here rather than ported.

## This package replaces two

`laranail/password-tools` and `laranail/password-history`, whose credits are carried above.

---

[← Docs index](../README.md#documentation)
