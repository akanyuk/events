package main

import (
	"bytes"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"strings"
	"time"
)

// Post is one rendered Bot API call produced by the site.
type Post struct {
	ID        int64          `json:"id"`
	Method    string         `json:"method"`
	Params    map[string]any `json:"params"`
	ExpiresAt int64          `json:"expires_at"`
}

// Ack is the delivery result reported back to the site.
type Ack struct {
	ID          int64
	OK          bool
	MessageID   int64
	ErrorCode   int
	Description string
	RetryAfter  int
}

// OutboxClient talks to the signed `POST /api/telegram/outbox` endpoint.
type OutboxClient struct {
	SiteURL  string
	Secret   string
	WorkerID string
	HTTP     *http.Client
	Now      func() time.Time
}

// NewOutboxClient builds the client from the worker config.
func NewOutboxClient(cfg Config) *OutboxClient {
	return &OutboxClient{
		SiteURL:  strings.TrimRight(cfg.SiteURL, "/"),
		Secret:   cfg.Secret,
		WorkerID: cfg.WorkerID,
		HTTP:     &http.Client{Timeout: cfg.HTTPTimeout},
		Now:      time.Now,
	}
}

type pullRequest struct {
	Action   string `json:"action"`
	TS       int64  `json:"ts"`
	WorkerID string `json:"worker_id"`
	Limit    int    `json:"limit"`
}

type ackRequest struct {
	Action      string `json:"action"`
	TS          int64  `json:"ts"`
	ID          int64  `json:"id"`
	OK          bool   `json:"ok"`
	MessageID   int64  `json:"message_id,omitempty"`
	ErrorCode   int    `json:"error_code,omitempty"`
	Description string `json:"description,omitempty"`
	RetryAfter  int    `json:"retry_after,omitempty"`
}

// Pull asks the site for up to `limit` pending posts.
func (c *OutboxClient) Pull(ctx context.Context, limit int) ([]Post, error) {
	if limit < 1 {
		limit = 1
	}
	if limit > 50 {
		limit = 50
	}

	body, err := json.Marshal(pullRequest{
		Action:   "pull",
		TS:       c.now().Unix(),
		WorkerID: c.workerID(),
		Limit:    limit,
	})
	if err != nil {
		return nil, fmt.Errorf("marshal pull request: %w", err)
	}

	raw, err := c.do(ctx, body)
	if err != nil {
		return nil, err
	}

	var response struct {
		OK    bool   `json:"ok"`
		Posts []Post `json:"posts"`
	}
	if err := json.Unmarshal(raw, &response); err != nil {
		return nil, fmt.Errorf("decode pull response: %w", err)
	}
	if !response.OK {
		return nil, fmt.Errorf("pull rejected: %s", strings.TrimSpace(string(raw)))
	}

	return response.Posts, nil
}

// Ack reports a delivery result. The site decides whether to retry.
func (c *OutboxClient) Ack(ctx context.Context, ack Ack) error {
	body, err := json.Marshal(ackRequest{
		Action:      "ack",
		TS:          c.now().Unix(),
		ID:          ack.ID,
		OK:          ack.OK,
		MessageID:   ack.MessageID,
		ErrorCode:   ack.ErrorCode,
		Description: ack.Description,
		RetryAfter:  ack.RetryAfter,
	})
	if err != nil {
		return fmt.Errorf("marshal ack request: %w", err)
	}

	raw, err := c.do(ctx, body)
	if err != nil {
		return err
	}

	var response struct {
		OK bool `json:"ok"`
	}
	if err := json.Unmarshal(raw, &response); err != nil {
		return fmt.Errorf("decode ack response: %w", err)
	}
	if !response.OK {
		return fmt.Errorf("ack rejected: %s", strings.TrimSpace(string(raw)))
	}

	return nil
}

func (c *OutboxClient) do(ctx context.Context, body []byte) ([]byte, error) {
	url := strings.TrimRight(c.SiteURL, "/") + "/api/telegram/outbox"
	request, err := http.NewRequestWithContext(ctx, http.MethodPost, url, bytes.NewReader(body))
	if err != nil {
		return nil, fmt.Errorf("build outbox request: %w", err)
	}
	request.Header.Set("Content-Type", "application/json")
	request.Header.Set("Accept", "application/json")
	request.Header.Set("X-Telegram-Signature", Sign(body, c.Secret))

	response, err := c.httpClient().Do(request)
	if err != nil {
		return nil, fmt.Errorf("outbox request: %w", err)
	}
	defer response.Body.Close()

	raw, err := io.ReadAll(io.LimitReader(response.Body, 1<<20))
	if err != nil {
		return nil, fmt.Errorf("read outbox response: %w", err)
	}

	if response.StatusCode < 200 || response.StatusCode >= 300 {
		return nil, fmt.Errorf("outbox status %d: %s", response.StatusCode, strings.TrimSpace(string(raw)))
	}

	return raw, nil
}

func (c *OutboxClient) httpClient() *http.Client {
	if c.HTTP != nil {
		return c.HTTP
	}
	return &http.Client{Timeout: 10 * time.Second}
}

func (c *OutboxClient) now() time.Time {
	if c.Now != nil {
		return c.Now()
	}
	return time.Now()
}

func (c *OutboxClient) workerID() string {
	if strings.TrimSpace(c.WorkerID) == "" {
		return "telegram-worker"
	}
	return c.WorkerID
}
