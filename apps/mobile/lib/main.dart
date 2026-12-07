// Flutter 3.50 marks the Material library deprecated during the package split;
// keep the stable Flutter Material widgets until the replacement package is
// available as a declared, supported dependency.
// ignore_for_file: deprecated_member_use
import 'package:flutter/material.dart';

import 'api/profitlens_api_client.dart';

void main() {
  runApp(const ProfitLensApp());
}

class ProfitLensApp extends StatelessWidget {
  const ProfitLensApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'ProfitLens',
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        brightness: Brightness.dark,
        colorScheme: ColorScheme.fromSeed(
          seedColor: const Color(0xFF83CDBE),
          brightness: Brightness.dark,
          surface: const Color(0xFF111E2F),
        ),
        scaffoldBackgroundColor: const Color(0xFF0B1220),
        useMaterial3: true,
      ),
      home: const FoundationHomePage(),
    );
  }
}

class FoundationHomePage extends StatefulWidget {
  const FoundationHomePage({super.key});

  @override
  State<FoundationHomePage> createState() => _FoundationHomePageState();
}

class _FoundationHomePageState extends State<FoundationHomePage> {
  final ProfitLensApiClient _api = ProfitLensApiClient();
  late Future<String> _apiStatus;

  @override
  void initState() {
    super.initState();
    _apiStatus = _checkApi();
  }

  Future<String> _checkApi() async {
    try {
      final response = await _api.health();
      return 'Connected to ${response['service'] ?? 'ProfitLens API'}.';
    } on ProfitLensApiException catch (error) {
      return error.message;
    } catch (_) {
      return 'API is not reachable. Start the local API and retry.';
    }
  }

  @override
  void dispose() {
    _api.close();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('ProfitLens'),
        actions: [
          IconButton(
            tooltip: 'Check API connection again',
            onPressed: () => setState(() => _apiStatus = _checkApi()),
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: SafeArea(
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 560),
            child: Padding(
              padding: const EdgeInsets.all(24),
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'BUSINESS CLARITY, BUILT FROM YOUR RECORDS',
                    style: Theme.of(context).textTheme.labelSmall?.copyWith(
                          color: const Color(0xFF83CDBE),
                          letterSpacing: 1.6,
                          fontWeight: FontWeight.bold,
                        ),
                  ),
                  const SizedBox(height: 22),
                  Text(
                    'See where your business makes and loses money.',
                    style: Theme.of(context).textTheme.headlineLarge?.copyWith(
                          fontWeight: FontWeight.w700,
                          height: 1.1,
                        ),
                  ),
                  const SizedBox(height: 18),
                  Text(
                    'Your secure business workspace is being prepared. '
                    'Connect the API to continue with setup.',
                    style: Theme.of(context).textTheme.bodyLarge?.copyWith(
                          color: const Color(0xFF9BAEC0),
                          height: 1.6,
                        ),
                  ),
                  const SizedBox(height: 30),
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(18),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Icon(Icons.cloud_outlined,
                              color: Color(0xFF83CDBE)),
                          const SizedBox(width: 14),
                          Expanded(
                            child: FutureBuilder<String>(
                              future: _apiStatus,
                              builder: (context, snapshot) => Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(snapshot.connectionState ==
                                          ConnectionState.waiting
                                      ? 'Connecting'
                                      : (snapshot.hasError
                                          ? 'Connection unavailable'
                                          : 'API status')),
                                  const SizedBox(height: 6),
                                  Text(snapshot.data ?? 'Checking connection…'),
                                ],
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
