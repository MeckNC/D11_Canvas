# Install and Setup

## MCP Server

The [MCP project](https://www.drupal.org/project/mcp) 2.x is becoming an umbrella package: it drops its own JSON-RPC server and plugin API, and instead installs and configures [MCP Server](https://www.drupal.org/project/mcp_server), MCP Server Tool Bridge, and Tool Belt. MCP 2.x is still in development, so this guide sets up that stack manually. The 1.x `mcp` module remains usable during the transition.

### Configurations >> MCP Plugins

This configuration page applies to the 1.x `mcp` module, not MCP Server. The `/admin/config/mcp/plugins` page lists the plugins and their status. Plugins are enabled by default once their requirements are met; to enable or disable a plugin, or limit it to specific roles, use its **Configure** link:

- **General MCP**: general MCP functionality and basic tools.
- **Content**: MCP integration with Drupal content and fields.
- **Tool API**: expose Tool API tools through the 1.x `mcp` module.
- **AI Function Calling**: expose function-calling tools through the legacy MCP integration.
- **JSON:API** (optional): search and retrieve content using Drupal JSON:API.
- **AI Agent Calling** (optional): AI agent calling functionality.
- **Drush Commands** (optional): call Drush commands; intended for development only.

For new setups using MCP Server, expose Tool API tools with MCP Server Tool Bridge instead; it does not use the 1.x MCP Plugins page.

MCP Server supports Drupal 10 and 11 and requires PHP 8.3 or later. Drush 13 or later is required for the STDIO transport. Install and enable it with:

```bash
composer require 'drupal/mcp_server:^2.0@beta'
drush pm:enable mcp_server
```

For HTTP access, grant the **Access MCP server** permission to the roles that should reach the `/mcp` endpoint. This permission is not granted by default. For STDIO clients, provide a Drupal username or ID to the `mcp:server` Drush command; tool calls run with that account's permissions.

## Tool Belt

Tool Belt extends the Tool module with ready-made tool plugins for common Drupal operations. Install both packages, then enable the Content, Entity, and System submodules plus Tool Explorer:

```bash
composer require 'drupal/tool:^1.0@beta' 'drupal/tool_belt:^1.0@alpha'
drush en tool_belt_content tool_belt_entity tool_belt_system tool_explorer -y
```

Enable other Tool Belt modules as needed:

- `tool_belt_user`: user and role tools.
- `tool_belt_content_translation`: entity translation tools.
- `tool_belt_content_moderation`: moderation workflow tools.
- `tool_belt_image_style`: image style tools.
- `tool_belt_workspace`: workspace tools.

The `tool_ai_connector` module remains a submodule of Tool and provides function calls for the Drupal AI module. Enable it only if using that integration; it is not required for MCP Server Tool Bridge.

List available tools and run a sample system status tool:

```bash
drush tool:list
drush tool:run tool_belt:system_status --uid=1
```

You can also browse and run tools in Tool Explorer at `/admin/config/development/tool-explorer`. To expose Tool API tools to MCP Server clients, install [MCP Server Tool Bridge](https://www.drupal.org/project/mcp_server_tool_bridge):

```bash
composer require 'drupal/mcp_server_tool_bridge:^1.0@beta'
drush pm:enable mcp_server_tool_bridge
```

Then configure the mappings at `/admin/config/services/mcp-server/tools`. The Tool API itself does not ship a tool collection; Tool Belt modules provide tools for Tool Explorer, Drush, AI integrations, and MCP Server.
