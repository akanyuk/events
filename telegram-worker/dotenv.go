package main

import (
	"bufio"
	"fmt"
	"os"
	"strings"
)

// LoadEnvFile parses a small `.env` file: KEY=VALUE lines, optional `export `
// prefix, comments starting with `#`, and single/double quoted values.
// Inline comments are not stripped because values such as URLs may contain `#`.
func LoadEnvFile(path string) (map[string]string, error) {
	file, err := os.Open(path)
	if err != nil {
		return nil, err
	}
	defer file.Close()

	values := make(map[string]string)
	scanner := bufio.NewScanner(file)
	lineNo := 0

	for scanner.Scan() {
		lineNo++
		line := strings.TrimSpace(scanner.Text())
		if line == "" || strings.HasPrefix(line, "#") {
			continue
		}
		if strings.HasPrefix(line, "export ") {
			line = strings.TrimSpace(strings.TrimPrefix(line, "export "))
		}

		delimiter := strings.Index(line, "=")
		if delimiter <= 0 {
			return nil, fmt.Errorf("%s: line %d: expected KEY=VALUE", path, lineNo)
		}

		key := strings.TrimSpace(line[:delimiter])
		value := strings.TrimSpace(line[delimiter+1:])
		if key == "" {
			return nil, fmt.Errorf("%s: line %d: empty key", path, lineNo)
		}

		if len(value) >= 2 && ((value[0] == '"' && value[len(value)-1] == '"') ||
			(value[0] == '\'' && value[len(value)-1] == '\'')) {
			value = value[1 : len(value)-1]
		}

		values[key] = value
	}

	if err := scanner.Err(); err != nil {
		return nil, fmt.Errorf("%s: %w", path, err)
	}

	return values, nil
}
