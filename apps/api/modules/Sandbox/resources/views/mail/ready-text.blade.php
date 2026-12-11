{!! $name !== '' ? $t('hello', ['name' => $name]) : $t('hello_anon') !!}

{!! $t('intro') !!}

{!! $t('academy_label') !!}: {!! $academy !!}
{!! $t('open') !!}:
{!! $openUrl !!}

{!! $t('until_label') !!}: {!! $expiresLocal !!} ({!! $t('until_zone') !!})
{!! $t('until_utc', ['time' => $expiresUtc]) !!}
{!! $t('until_note') !!}

== {!! $t('roles_title') !!} ==
{!! $t('roles_lead') !!}
@foreach ($roles as $r)

* {!! $t('roles.'.$r['role']) !!}{!! $r['person'] !== '' ? ' — '.$r['person'] : '' !!}
  {!! $t('login') !!}: {!! $r['email'] !!}
@if ($r['password'] !== '')
  {!! $t('password') !!}: {!! $r['password'] !!}
@endif
  {!! $t('enter') !!}: {!! $r['enter_url'] !!}
  {!! $t('sign_in_page') !!}: {!! $r['sign_in_url'] !!}
@endforeach

{!! $t('app_code') !!} {!! $appCode !!}

== {!! $t('notes_title') !!} ==
- {!! $t('note_fictional') !!}
- {!! $t('note_once') !!}
- {!! $t('note_private') !!}

{!! $t('cta_title') !!} {!! $t('cta_body') !!}
{!! $t('cta') !!}: {!! $demoUrl !!}
{!! $t('contact', ['email' => 'sanad@progma.tech']) !!}

--
{!! $t('footer') !!} https://progma.tech
{!! $t('footer_why') !!}
