import 'package:material_ui/material_ui.dart' hide Page;
import 'package:flutter/services.dart';

import '../theme.dart';
import '../widgets.dart';

class Welcome extends StatelessWidget {
  const Welcome({super.key});

  @override
  Widget build(BuildContext context) => Scaffold(
    body: SafeArea(
      child: LayoutBuilder(
        builder: (context, box) => SingleChildScrollView(
          child: ConstrainedBox(
            constraints: BoxConstraints(minHeight: box.maxHeight),
            child: Center(
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 480),
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
                  child: Column(children: [
                    Image.asset('assets/images/logo.png', height: 58, semanticLabel: 'InfraHub'),
                    SitePicture(height: (box.maxHeight - 380).clamp(180, 460)),
                    const Text('Welcome', style: TextStyle(fontSize: 32)),
                    const Padding(
                      padding: EdgeInsets.fromLTRB(20, 8, 20, 26),
                      child: Text('Manage projects, track progress and report from site, with or without a connection.', textAlign: TextAlign.center, style: TextStyle(color: Look.soft)),
                    ),
                    FilledButton(onPressed: () => open(context, const SignIn()), child: const Text('Login')),
                    const SizedBox(height: 10),
                    FilledButton(
                      style: FilledButton.styleFrom(backgroundColor: Look.black, foregroundColor: Colors.white),
                      onPressed: () => showDialog<void>(
                        context: context,
                        builder: (context) => AlertDialog(
                          title: const Text('First time here'),
                          content: const Text("Your company's administrator adds you to InfraHub. You then get an email with a link to choose your password. After that, log in here with your email."),
                          actions: [TextButton(onPressed: () => Navigator.pop(context), child: const Text('OK'))],
                        ),
                      ),
                      child: const Text('First time here'),
                    ),
                  ]),
                ),
              ),
            ),
          ),
        ),
      ),
    ),
  );
}

class SignIn extends StatefulWidget {
  const SignIn({super.key});
  @override
  State<SignIn> createState() => _SignInState();
}

class _SignInState extends State<SignIn> {
  final _email = TextEditingController(), _password = TextEditingController();
  String? _problem;
  bool _busy = false, _hidden = true;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _go() async {
    if (_busy) return;
    if (_email.text.trim().isEmpty || _password.text.isEmpty) return setState(() => _problem = 'Enter your email and password.');
    setState(() { _busy = true; _problem = null; });
    try {
      await Hub.of(context).signIn(_email.text, _password.text);
      TextInput.finishAutofillContext();
    } catch (e) {
      if (mounted) setState(() => _problem = '$e');
    }
    if (mounted) setState(() => _busy = false);
  }

  @override
  Widget build(BuildContext context) => Page(
    title: 'Login',
    child: AutofillGroup(
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        const SizedBox(height: 24),
        if (_problem != null) Padding(padding: const EdgeInsets.only(bottom: 14), child: Semantics(liveRegion: true, child: Text(_problem!, style: const TextStyle(color: Look.orange)))),
        TextField(controller: _email, decoration: const InputDecoration(labelText: 'Email'), keyboardType: TextInputType.emailAddress, autocorrect: false, textInputAction: TextInputAction.next, autofillHints: const [AutofillHints.username]),
        const SizedBox(height: 14),
        TextField(
          controller: _password, obscureText: _hidden, onSubmitted: (_) => _go(), autofillHints: const [AutofillHints.password],
          decoration: InputDecoration(labelText: 'Password', suffixIcon: IconButton(tooltip: _hidden ? 'Show password' : 'Hide password', icon: Icon(_hidden ? Icons.visibility_outlined : Icons.visibility_off_outlined), onPressed: () => setState(() => _hidden = !_hidden))),
        ),
        const SizedBox(height: 22),
        FilledButton(onPressed: _busy ? null : _go, child: Text(_busy ? 'Logging in…' : 'Login')),
        const SizedBox(height: 18),
        const Text('Forgot your password? Open InfraHub in your browser and choose "Forgot password".', textAlign: TextAlign.center, style: Look.small),
      ]),
    ),
  );
}
