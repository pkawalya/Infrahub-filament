@extends('mobile.layout')
@section('title', 'Sign in')

@section('bare')
<main class="welcome">
    <img src="/logo/infrahub-logo-dark.png" alt="InfraHub" height="56" style="align-self:center;margin-top:12px">
    <div id="welcome" class="grow" style="display:flex;flex-direction:column;justify-content:flex-end">
        <img class="hero" style="flex:1;min-height:0;max-height:none" src="/images/site.svg" alt="">
        <h1 style="font-size:32px;text-align:center;flex:none">Welcome</h1>
        <p class="soft" style="text-align:center;margin:8px 24px 26px;font-size:15px">Manage projects, track progress and report from site, with or without a connection.</p>
        <button class="btn go" id="show-login">Login</button>
        <button class="btn dark" id="show-help" style="margin-top:10px">First time here</button>
    </div>
    <form id="login" hidden style="margin:auto 0">
        <h1 style="font-size:28px">Login</h1>
        <p id="problem" class="note" role="alert" hidden style="margin-top:14px"></p>
        <label for="email">Email</label>
        <input class="input" id="email" type="email" autocomplete="username" required>
        <label for="password">Password</label>
        <input class="input" id="password" type="password" autocomplete="current-password" required>
        <button class="btn go" style="margin-top:22px">Login</button>
        <p style="text-align:center;margin-top:18px"><a href="/app/password-reset/request" style="text-decoration:underline">Forgot your password?</a></p>
    </form>
    <dialog class="sheet" id="help">
        <h2 style="margin-top:0">First time here</h2>
        <p>Your company's administrator adds you to InfraHub. You then get an email with a link to choose your password. After that, log in here with your email.</p>
        <form method="dialog" style="margin-top:18px"><button class="btn go">OK</button></form>
    </dialog>
</main>
@endsection

@push('scripts')
<script>
(() => {
    if (localStorage.getItem('m_token')) { location.replace('/mobile'); return; }
    const $ = (id) => document.getElementById(id);
    $('show-login').onclick = () => { $('welcome').hidden = true; $('welcome').style.display = 'none'; $('login').hidden = false; $('email').focus(); };
    $('show-help').onclick = () => $('help').showModal();
    $('login').onsubmit = async (e) => {
        e.preventDefault();
        const button = e.target.querySelector('button'), problem = $('problem');
        button.disabled = true; problem.hidden = true;
        try {
            const res = await fetch('/api/v1/auth/login', { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ email: $('email').value.trim(), password: $('password').value, device_name: 'phone web' }) });
            const body = await res.json().catch(() => ({}));
            if (res.ok && body.data?.token) {
                localStorage.setItem('m_token', body.data.token);
                localStorage.setItem('m_user', JSON.stringify(body.data.user));
                location.replace('/mobile');
                return;
            }
            problem.textContent = res.status === 422 ? 'Wrong email or password.' : (body.message || 'Login failed. Try again.');
        } catch { problem.textContent = 'No connection. Check your internet and try again.'; }
        problem.hidden = false; button.disabled = false;
    };
})();
</script>
@endpush
