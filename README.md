# MFA Protect

[![CI](https://github.com/xperseguers/t3ext-mfa-protect/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/xperseguers/t3ext-mfa-protect/actions/workflows/ci.yml)
[![Latest Stable Version](https://poser.pugx.org/causal/mfa-protect/v/stable)](https://extensions.typo3.org/extension/mfa_protect/)
[![License](https://img.shields.io/github/license/xperseguers/t3ext-mfa-protect.svg?style=flat-square&label=License)](https://github.com/xperseguers/t3ext-mfa-protect/blob/main/LICENSE)
[![Total Downloads](https://poser.pugx.org/causal/mfa-protect/d/total)](https://packagist.org/packages/causal/mfa-protect)

This extension lets you force the use of a recent MFA token before rendering a
content element.

This may be used together with standard access restrictions in TYPO3 such as
being part of one or more Frontend user groups.

This screenshot shows how a given content element will be protected:

![Protected content][protected-content]

[protected-content]: https://raw.githubusercontent.com/xperseguers/t3ext-mfa-protect/master/Documentation/Images/protected-content.png "Protected content"


## Installation

Install the extension either from
[TYPO3 Extension Repository (TER)](https://extensions.typo3.org/extension/mfa_protect/),
or from packagist.org with Composer:

```bash
composer require causal/mfa-protect
```

In addition, you will need some extension adding support for Frontend MFA. At the
time of writing, the only one the author can think of is its own extension
[EXT:mfa_frontend](https://extensions.typo3.org/extension/mfa_frontend).

You may install it either from TER as well, or with Composer:

```bash
composer require causal/mfa-frontend
```


## Configuration

Include the static template "Protect MFA" to your (main) TypoScript template.

You can then use the Constants Editor or pure TypoScript to override the template
location and the validity of the MFA token (it defaults to 30 minutes).

**Hint:** the validity of the MFA token supports
[stdWrap](https://docs.typo3.org/m/typo3/reference-typoscript/main/en-us/Functions/Stdwrap.html) :-)


## Usage

Edit any content element, switch to Access and toggle the MFA protect flag. That's it!

![Access flag][access-flag]

[access-flag]: https://raw.githubusercontent.com/xperseguers/t3ext-mfa-protect/main/Documentation/Images/access-flag.png "Access Flag"


## Using the MFA proof in your own extension

The proof of a recent MFA verification is bound to the frontend session and is exposed
as a service, so that you can protect sensitive actions (exports, downloads, AJAX endpoints,
plugin actions) the very same way as protected content elements:

```php
use Causal\MfaProtect\Service\MfaProofServiceInterface;

if (!$mfaProofService->isRecent($frontendUser, 1800)) {
    // Ask for a one-time password, then call $mfaProofService->verify() and ->markVerified()
}
```

Only the proof stored in the current session is trusted: a verification done on another
device (or a session created without MFA, e.g. when impersonating a user) never unlocks
anything. An MFA provider may tell that a session has been authenticated with MFA at login
by storing a timestamp in the session data key `mfa_frontend.authenticated_at`.


## Guarding plugin actions

Sensitive actions of your own Extbase plugins (delete an account, change an e-mail address, ...) can require a
recent proof of MFA in the current session. Use the trait in your controller and mark the actions with the
attribute:

```php
use Causal\MfaProtect\Attribute\RequiresMfa;
use Causal\MfaProtect\Traits\GuardsActionsTrait;

class AccountController extends ActionController
{
    use GuardsActionsTrait;

    #[RequiresMfa(maxAge: 300)]
    public function deleteAction(): ResponseInterface
    {
        // Only reached if the session passed MFA within the last 5 minutes
    }
}
```

The attribute may also be put on the class to guard all of its actions (default `maxAge`: 300 seconds). The check
runs before the arguments are validated. Without a recent proof, the action is not called and "403 Forbidden" is
returned, unless a listener of the PSR-14 event `Causal\MfaProtect\Event\MfaStepUpRequired` provides another
response (typically a redirect to a page with a protected content element asking for a one-time password):

```php
#[AsEventListener]
final class RedirectToStepUp
{
    public function __invoke(MfaStepUpRequired $event): void
    {
        $event->setResponse(new RedirectResponse('/step-up?return=' . urlencode((string)$event->getRequest()->getUri())));
    }
}
```

Anonymous visitors are always denied. Make sure the guarded actions are not cached (non-cacheable action in
`configurePlugin()`).


## Brute-force protection

After a number of consecutive invalid one-time passwords, the user is locked out for a while:
even a valid code is rejected during that time. Both values are configurable in the
extension configuration (`maxFailedAttempts`, default `5`, `0` disables the lockout, and
`lockoutDuration`, default `15` minutes counted from the last failed attempt).


## Audit trail

The following PSR-14 events are dispatched so that you can log them:

- `Causal\MfaProtect\Event\MfaStepUpSucceeded`
- `Causal\MfaProtect\Event\MfaStepUpFailed`
- `Causal\MfaProtect\Event\MfaStepUpLockedOut`
- `Causal\MfaProtect\Event\ProtectedContentServed` (also gives the uid of the content element)

All of them provide the frontend user (and the request, if available).
