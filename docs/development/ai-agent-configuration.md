# AI and Agent Configuration Directories

This project uses multiple AI/agent configuration directories for different tools and purposes.

## Directory Overview

### `.ai/` - General AI Rules
Contains rules and guidelines for AI interactions across the project.

**Structure:**
```
.ai/
└── rules/           # AI behavior rules and guidelines
    ├── architecture-modules.md
    ├── architecture-query-layer.md
    ├── architecture-services.md
    ├── authorization-call-site.md
    ├── authorization-home.md
    └── ... (other rule files)
```

### `.claude/` - Claude-Specific Skills
Contains skills and configurations specific to Claude AI.

**Structure:**
```
.claude/
└── skills/          # Claude-specific skills
    ├── configuring-horizon/
    ├── deploying-to-cloud/
    ├── infer-conventions/
    ├── laravel-best-practices/
    ├── tailwindcss-development/
    ├── telescope-debugging/
    └── testing-best-practices/
```

### `.kilo/` - Kilo Agent Plans
Contains plans and configurations for the Kilo agent system.

**Structure:**
```
.kilo/
├── kilo.jsonc       # Kilo configuration
└── plans/           # Implementation plans
    ├── 1794934112117-in-app-form-assignment-system.md
    ├── 1794935807420-file-storage-minio-nextcloud-prompt.md
    └── ... (other plan files)
```

### `.mimocode/` - MimoCode Configuration
Contains configuration and lock files for MimoCode.

**Structure:**
```
.mimocode/
├── .cron-lock       # Cron job lock file
└── .gitignore       # Git ignore rules for MimoCode
```

## Purpose and Usage

### When to Use Which Directory
- **`.ai/rules/`**: General AI behavior rules that apply to all AI interactions
- **`.claude/skills/`**: Specific skills and knowledge for Claude AI agent
- **`.kilo/plans/`**: Structured implementation plans for agent-assisted development
- **`.mimocode/`**: Configuration for MimoCode tooling

### Adding New Rules/Skills
1. **AI Rules**: Add to `.ai/rules/` with clear, actionable guidelines
2. **Claude Skills**: Add to `.claude/skills/` with specific skill definitions
3. **Kilo Plans**: Create new plan files in `.kilo/plans/` for agent tasks

### Best Practices
- Keep rules focused and specific to their domain
- Use clear, descriptive filenames
- Document the purpose of each rule/skill
- Regularly review and update configurations
- Ensure consistency across similar rules in different directories

## Related Documentation
- [Agent Development Guide](../development/agents.md)
- [Project Architecture](../architecture/overview.md)
- [Testing Guidelines](../testing/quick-start.md)