import 'package:material_ui/material_ui.dart';

import 'api.dart';

void main() => runApp(const RiceFlowApp());

class RiceFlowApp extends StatefulWidget {
  final RiceFlowApi? api;
  const RiceFlowApp({super.key, this.api});

  @override
  State<RiceFlowApp> createState() => _RiceFlowAppState();
}

class _RiceFlowAppState extends State<RiceFlowApp> {
  late RiceFlowApi _api;

  @override
  void initState() {
    super.initState();
    _api = widget.api ?? RiceFlowApi();
  }

  @override
  void didUpdateWidget(RiceFlowApp oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.api != widget.api) {
      _api.close();
      _api = widget.api ?? RiceFlowApi();
    }
  }

  @override
  void dispose() {
    _api.close();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => MaterialApp(
    title: 'RiceFlow',
    theme: ThemeData(
      fontFamily: 'IBM Plex Sans',
      textTheme: const TextTheme(
        headlineMedium: TextStyle(
          fontFamily: 'Bricolage Grotesque',
          fontSize: 28,
        ),
      ),
      colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xff1f5a3d)),
      scaffoldBackgroundColor: const Color(0xfff6f8f6),
      useMaterial3: true,
    ),
    home: CatalogSession(key: ObjectKey(_api), api: _api),
  );
}

class CatalogSession extends StatefulWidget {
  final RiceFlowApi api;
  const CatalogSession({super.key, required this.api});
  @override
  State<CatalogSession> createState() => _CatalogSessionState();
}

class _CatalogSessionState extends State<CatalogSession> {
  final _form = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _password = TextEditingController();
  List<Business>? _businesses;
  Business? _business;
  List<Product> _products = [];
  bool _busy = false;
  String? _error;
  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _login() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await widget.api.login(_email.text.trim(), _password.text);
      final businesses = await widget.api.businesses();
      if (!mounted) return;
      setState(() {
        _businesses = businesses;
        _business = businesses.isEmpty ? null : businesses.first;
        _products = [];
        _password.clear();
      });
      if (businesses.isNotEmpty) {
        final products = await widget.api.products(businesses.first.id);
        if (mounted) setState(() => _products = products);
      }
    } catch (error) {
      if (mounted) {
        setState(() {
          if (error is ApiException &&
              (error.statusCode == 401 || error.statusCode == 403)) {
            _businesses = null;
            _business = null;
            _products = [];
            _password.clear();
            _error = 'Inventory is unavailable. Sign in again or choose an authorized store.';
          } else {
            _error = _businesses == null
                ? 'Sign in failed. $error'
                : 'Cannot refresh stock. $error';
          }
        });
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _refresh([Business? business]) async {
    if (_busy) return;
    final selected = business ?? _business;
    if (selected == null) return;
    setState(() {
      if (_business?.id != selected.id) _products = [];
      _business = selected;
      _busy = true;
      _error = null;
    });
    try {
      final products = await widget.api.products(selected.id);
      if (mounted) {
        setState(() {
          _business = selected;
          _products = products;
        });
      }
    } catch (error) {
      if (mounted) {
        final unauthorized =
            error is ApiException &&
            (error.statusCode == 401 || error.statusCode == 403);
        setState(() {
          _products = [];
          if (unauthorized) {
            _businesses = null;
            _business = null;
            _error = 'Inventory is unavailable. Sign in again or choose an authorized store.';
          } else {
            _error = error is ApiException
                ? error.message
                : 'Cannot refresh inventory. Try again.';
          }
        });
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _logout() async {
    setState(() => _busy = true);
    try {
      await widget.api.logout();
    } catch (_) {
      // The local token is cleared even if the server cannot be reached.
    }
    if (mounted) {
      setState(() {
        _businesses = null;
        _business = null;
        _products = [];
        _busy = false;
        _error = null;
      });
    }
  }

  String _kg(int grams) =>
      '${(grams / 1000).toStringAsFixed(grams % 1000 == 0 ? 0 : 3)} kg';
  String _price(int cents) =>
      '₱${cents ~/ 100}.${(cents % 100).toString().padLeft(2, '0')}';
  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: const Row(
        children: [Icon(Icons.grass), SizedBox(width: 8), Text('RiceFlow')],
      ),
      actions: [
        if (_businesses != null)
          IconButton(
            onPressed: _busy ? null : _logout,
            tooltip: 'Sign out',
            icon: const Icon(Icons.logout),
          ),
      ],
    ),
    body: _businesses == null ? _loginForm() : _catalog(),
  );
  Widget _loginForm() => Center(
    child: SingleChildScrollView(
      padding: const EdgeInsets.all(24),
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 400),
        child: Form(
          key: _form,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                'Your rice, ready for pickup.',
                style: Theme.of(context).textTheme.headlineMedium,
              ),
              const SizedBox(height: 12),
              const Text('Sign in with your invited pilot account.'),
              const SizedBox(height: 24),
              TextFormField(
                controller: _email,
                decoration: const InputDecoration(
                  labelText: 'Email address',
                  border: OutlineInputBorder(),
                ),
                keyboardType: TextInputType.emailAddress,
                autofillHints: const [AutofillHints.username],
                validator: (value) => value == null || !value.contains('@')
                    ? 'Enter your email address.'
                    : null,
              ),
              const SizedBox(height: 16),
              TextFormField(
                controller: _password,
                decoration: const InputDecoration(
                  labelText: 'Password',
                  border: OutlineInputBorder(),
                ),
                obscureText: true,
                autofillHints: const [AutofillHints.password],
                validator: (value) => value == null || value.isEmpty
                    ? 'Enter your password.'
                    : null,
                onFieldSubmitted: (_) {
                  if (!_busy) _login();
                },
              ),
              if (_error != null)
                Padding(
                  padding: const EdgeInsets.only(top: 16),
                  child: Text(
                    _error!,
                    style: TextStyle(
                      color: Theme.of(context).colorScheme.error,
                    ),
                  ),
                ),
              const SizedBox(height: 24),
              FilledButton(
                onPressed: _busy ? null : _login,
                child: Text(_busy ? 'Signing in…' : 'Sign in'),
              ),
              const SizedBox(height: 16),
              const Text(
                'Invitation-based pilot. Demo records are fictional.',
                textAlign: TextAlign.center,
              ),
            ],
          ),
        ),
      ),
    ),
  );
  Widget _catalog() => RefreshIndicator(
    onRefresh: () => _refresh(),
    child: ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.all(24),
      children: [
        if (_businesses!.isEmpty)
          const Text(
            'No business membership yet. Contact your pilot administrator.',
          )
        else ...[
          InputDecorator(
            decoration: const InputDecoration(
              labelText: 'Your store',
              border: OutlineInputBorder(),
            ),
            child: DropdownButtonHideUnderline(
              child: DropdownButton<int>(
                value: _business?.id,
                isExpanded: true,
                items: _businesses!
                    .map(
                      (b) => DropdownMenuItem(value: b.id, child: Text(b.name)),
                    )
                    .toList(),
                onChanged: _busy
                    ? null
                    : (id) {
                        if (id != null) {
                          _refresh(_businesses!.firstWhere((b) => b.id == id));
                        }
                      },
              ),
            ),
          ),
          const SizedBox(height: 16),
          if (_business?.isDemo ?? false)
            const Chip(
              label: Text('Fictional demo data'),
              avatar: Icon(Icons.info_outline),
            ),
          const SizedBox(height: 8),
          Text('Shop rice', style: Theme.of(context).textTheme.headlineMedium),
          const Text('Private inventory for authorized store staff.'),
          const SizedBox(height: 16),
          if (_busy) const LinearProgressIndicator(),
          if (_error != null) ...[
            Text(
              _error!,
              style: TextStyle(color: Theme.of(context).colorScheme.error),
            ),
            TextButton(
              onPressed: () => _refresh(),
              child: const Text('Try again'),
            ),
          ],
          if (_products.isEmpty && !_busy)
            const Text('Inventory is unavailable. Pull down to try again.'),
          ..._products.map(
            (p) => Card(
              child: ListTile(
                contentPadding: const EdgeInsets.all(16),
                leading: const Icon(Icons.grass),
                title: Text(p.name),
                subtitle: Text(
                  '${_kg(p.sackGrams)} sack · ${_kg(p.availableGrams)} available',
                ),
                trailing: Text(_price(p.priceCentavos)),
                onTap: () => showDialog<void>(
                  context: context,
                  builder: (context) => AlertDialog(
                    title: Text(p.name),
                    content: Text(
                      '${_kg(p.sackGrams)} per sack\n${_price(p.priceCentavos)}\n${_kg(p.availableGrams)} available\n\nPickup requests will be added in the next workflow.',
                    ),
                    actions: [
                      TextButton(
                        onPressed: () => Navigator.pop(context),
                        child: const Text('Close'),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ],
      ],
    ),
  );
}
