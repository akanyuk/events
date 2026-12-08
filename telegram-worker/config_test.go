package main

import (
	"strings"
	"testing"
	"time"
)

func env(values map[string]string) func(string) string {
	return func(key string) string {
		return values[key]
	}
}

func TestLoadConfigDefaults(t *testing.T) {
	cfg, err := LoadConfig(env(map[string]string{
		"EVENTS_SITE_URL":        "https://events.example.org/",
		"TELEGRAM_WORKER_SECRET": "secret",
		"TELEGRAM_BOT_TOKEN":     "token",
	}))
	if err != nil {
		t.Fatalf("LoadConfig: %v", err)
	}

	if cfg.SiteURL != "https://events.example.org" {
		t.Fatalf("SiteURL = %q", cfg.SiteURL)
	}
	if cfg.PollInterval != 5*time.Second {
		t.Fatalf("PollInterval = %v", cfg.PollInterval)
	}
	if cfg.Batch != 10 {
		t.Fatalf("Batch = %d", cfg.Batch)
	}
	if cfg.WorkerID != "telegram-worker" {
		t.Fatalf("WorkerID = %q", cfg.WorkerID)
	}
	if cfg.APIBase != "https://api.telegram.org" {
		t.Fatalf("APIBase = %q", cfg.APIBase)
	}
	if cfg.HTTPTimeout != 10*time.Second {
		t.Fatalf("HTTPTimeout = %v", cfg.HTTPTimeout)
	}
	if cfg.LogFile != "" {
		t.Fatalf("LogFile = %q", cfg.LogFile)
	}
}

func TestLoadConfigOverrides(t *testing.T) {
	cfg, err := LoadConfig(env(map[string]string{
		"EVENTS_SITE_URL":        "https://events.example.org",
		"TELEGRAM_WORKER_SECRET": "secret",
		"TELEGRAM_BOT_TOKEN":     "token",
		"TELEGRAM_POLL_INTERVAL": "1s",
		"TELEGRAM_BATCH":         "25",
		"TELEGRAM_WORKER_ID":     "vps-1",
		"TELEGRAM_API_BASE":      "http://127.0.0.1:8080/",
		"TELEGRAM_HTTP_TIMEOUT":  "3s",
		"TELEGRAM_LOG_FILE":      "/var/log/telegram-worker.log",
	}))
	if err != nil {
		t.Fatalf("LoadConfig: %v", err)
	}

	if cfg.PollInterval != time.Second || cfg.Batch != 25 || cfg.WorkerID != "vps-1" {
		t.Fatalf("unexpected config: %+v", cfg)
	}
	if cfg.APIBase != "http://127.0.0.1:8080" {
		t.Fatalf("APIBase = %q", cfg.APIBase)
	}
	if cfg.HTTPTimeout != 3*time.Second {
		t.Fatalf("HTTPTimeout = %v", cfg.HTTPTimeout)
	}
	if cfg.LogFile != "/var/log/telegram-worker.log" {
		t.Fatalf("LogFile = %q", cfg.LogFile)
	}
}

func TestLoadConfigRequiresSecrets(t *testing.T) {
	cases := []struct {
		name string
		env  map[string]string
	}{
		{"site", map[string]string{"TELEGRAM_WORKER_SECRET": "s", "TELEGRAM_BOT_TOKEN": "t"}},
		{"secret", map[string]string{"EVENTS_SITE_URL": "https://x", "TELEGRAM_BOT_TOKEN": "t"}},
		{"token", map[string]string{"EVENTS_SITE_URL": "https://x", "TELEGRAM_WORKER_SECRET": "s"}},
	}

	for _, tc := range cases {
		_, err := LoadConfig(env(tc.env))
		if err == nil {
			t.Fatalf("%s: expected an error", tc.name)
		}
		if !strings.Contains(err.Error(), tc.name) {
			t.Fatalf("%s: unexpected error %v", tc.name, err)
		}
	}
}

func TestLoadConfigRejectsBadDurations(t *testing.T) {
	for _, key := range []string{"TELEGRAM_POLL_INTERVAL", "TELEGRAM_HTTP_TIMEOUT"} {
		values := map[string]string{
			"EVENTS_SITE_URL":        "https://x",
			"TELEGRAM_WORKER_SECRET": "s",
			"TELEGRAM_BOT_TOKEN":     "t",
			key:                      "nope",
		}
		if _, err := LoadConfig(env(values)); err == nil {
			t.Fatalf("%s: expected an error", key)
		}
	}
}

func TestLoadConfigClampsBatch(t *testing.T) {
	base := map[string]string{
		"EVENTS_SITE_URL":        "https://x",
		"TELEGRAM_WORKER_SECRET": "s",
		"TELEGRAM_BOT_TOKEN":     "t",
	}

	values := map[string]string{"TELEGRAM_BATCH": "100"}
	for k, v := range base {
		values[k] = v
	}
	cfg, err := LoadConfig(env(values))
	if err != nil {
		t.Fatalf("LoadConfig: %v", err)
	}
	if cfg.Batch != 50 {
		t.Fatalf("Batch = %d", cfg.Batch)
	}

	values["TELEGRAM_BATCH"] = "0"
	cfg, err = LoadConfig(env(values))
	if err != nil {
		t.Fatalf("LoadConfig: %v", err)
	}
	if cfg.Batch != 1 {
		t.Fatalf("Batch = %d", cfg.Batch)
	}

	values["TELEGRAM_BATCH"] = "abc"
	if _, err := LoadConfig(env(values)); err == nil {
		t.Fatal("expected an error for a non-numeric batch")
	}
}
