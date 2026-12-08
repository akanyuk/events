package main

import (
	"fmt"
	"strconv"
	"strings"
	"time"
)

// Config is the worker configuration loaded from the environment.
type Config struct {
	SiteURL      string
	Secret       string
	BotToken     string
	WorkerID     string
	APIBase      string
	LogFile      string
	PollInterval time.Duration
	HTTPTimeout  time.Duration
	Batch        int
}

const (
	defaultPollInterval = 5 * time.Second
	defaultHTTPTimeout  = 10 * time.Second
	defaultBatch        = 10
	defaultWorkerID     = "telegram-worker"
	defaultAPIBase      = "https://api.telegram.org"
)

// LoadConfig reads the worker configuration. `getenv` is injected so tests do
// not depend on the process environment.
func LoadConfig(getenv func(string) string) (Config, error) {
	cfg := Config{
		SiteURL:      strings.TrimRight(strings.TrimSpace(getenv("EVENTS_SITE_URL")), "/"),
		Secret:       strings.TrimSpace(getenv("TELEGRAM_WORKER_SECRET")),
		BotToken:     strings.TrimSpace(getenv("TELEGRAM_BOT_TOKEN")),
		WorkerID:     strings.TrimSpace(getenv("TELEGRAM_WORKER_ID")),
		APIBase:      strings.TrimRight(strings.TrimSpace(getenv("TELEGRAM_API_BASE")), "/"),
		LogFile:      strings.TrimSpace(getenv("TELEGRAM_LOG_FILE")),
		PollInterval: defaultPollInterval,
		HTTPTimeout:  defaultHTTPTimeout,
		Batch:        defaultBatch,
	}

	if cfg.SiteURL == "" {
		return Config{}, fmt.Errorf("EVENTS_SITE_URL is required (site)")
	}
	if cfg.Secret == "" {
		return Config{}, fmt.Errorf("TELEGRAM_WORKER_SECRET is required (secret)")
	}
	if cfg.BotToken == "" {
		return Config{}, fmt.Errorf("TELEGRAM_BOT_TOKEN is required (token)")
	}
	if cfg.WorkerID == "" {
		cfg.WorkerID = defaultWorkerID
	}
	if cfg.APIBase == "" {
		cfg.APIBase = defaultAPIBase
	}

	if raw := strings.TrimSpace(getenv("TELEGRAM_POLL_INTERVAL")); raw != "" {
		d, err := time.ParseDuration(raw)
		if err != nil || d <= 0 {
			return Config{}, fmt.Errorf("TELEGRAM_POLL_INTERVAL is invalid: %q", raw)
		}
		cfg.PollInterval = d
	}
	if raw := strings.TrimSpace(getenv("TELEGRAM_HTTP_TIMEOUT")); raw != "" {
		d, err := time.ParseDuration(raw)
		if err != nil || d <= 0 {
			return Config{}, fmt.Errorf("TELEGRAM_HTTP_TIMEOUT is invalid: %q", raw)
		}
		cfg.HTTPTimeout = d
	}
	if raw := strings.TrimSpace(getenv("TELEGRAM_BATCH")); raw != "" {
		n, err := strconv.Atoi(raw)
		if err != nil {
			return Config{}, fmt.Errorf("TELEGRAM_BATCH is invalid: %q", raw)
		}
		if n < 1 {
			n = 1
		}
		if n > 50 {
			n = 50
		}
		cfg.Batch = n
	}

	return cfg, nil
}
