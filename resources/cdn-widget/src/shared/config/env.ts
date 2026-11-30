/**
 * Environment Configuration
 * Singleton class for managing application environment variables
 */
class Environment {
  private static instance: Environment;
  private readonly appTitle: string;
  private readonly apiBaseUrl: string;
  private readonly mode: string;

  private constructor() {
    this.appTitle = this.get("VITE_APP_TITLE", "Frontend Boilerplate");
    this.apiBaseUrl = this.get(
      "VITE_API_BASE_URL",
      "https://api.example.com/v1",
    );
    this.mode = this.get("VITE_ENV", "development");
  }

  private get(key: string, fallback: string): string {
    return import.meta.env[key] ?? fallback;
  }

  static getInstance(): Environment {
    if (!Environment.instance) {
      Environment.instance = new Environment();
    }
    return Environment.instance;
  }

  get APP_TITLE(): string {
    return this.appTitle;
  }

  get API_BASE_URL(): string {
    return this.apiBaseUrl;
  }

  get MODE(): string {
    return this.mode;
  }

  get IS_DEV(): boolean {
    return this.mode === "development";
  }

  get IS_PROD(): boolean {
    return this.mode === "production";
  }
}

// Export singleton instance
export const env = Environment.getInstance();
