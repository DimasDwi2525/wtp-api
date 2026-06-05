Saya ingin membangun sistem AI agent monitoring untuk aplikasi Laravel.

Arsitektur yang saya pilih:
Laravel MCP + Codex sebagai orchestrator eksternal + hasil analisa disimpan ke DB + ditampilkan di frontend app.

Target flow:
1. Laravel app mengumpulkan data 

2. Laravel menyediakan MCP tools untuk agent:
   - getAgentMemory
   - saveAgentAnalysis
   - saveAgentMemory

3. Codex CLI / Codex agent dipanggil sebagai orchestrator eksternal.
   Codex membaca data lewat Laravel MCP tools, melakukan analisa, lalu menyimpan hasil analisa kembali ke Laravel melalui MCP tool write.

4. Hasil analisa disimpan di database:
   - agent_reports
   - agent_memories
   - optional: agent_incidents

5. Frontend Laravel membaca hasil dari API biasa:
   - GET /api/agent/reports
   - GET /api/agent/reports/latest
   - GET /api/agent/reports/{id}
   - GET /api/agent/memories
   - GET /api/agent/health-summary

6. Output utama adalah dashboard aplikasi.
   Discord bot/notifikasi bisa dibuat opsional setelah flow utama stabil.

Prinsip penting:
- Jangan panggil Codex/OpenAI/Ollama langsung dari request frontend.
- Jangan parse log besar saat user buka dashboard.
- Semua analisa agent harus async lewat scheduler/worker/orchestrator eksternal.
- Laravel hanya menjadi data source, storage, MCP tool provider, dan API frontend.
- Codex menjadi otak/orchestrator.
- Hasil analisa harus disimpan dulu ke DB agar frontend cepat.
- List endpoint wajib pagination.
- Response API Laravel harus standar:
  {
    "success": true/false,
    "message": "...",
    "data": ...,
    "meta": ...,
    "errors": ...
  }

Saya juga ingin membahas kemungkinan:
- Codex CLI dipanggil oleh worker/scheduler eksternal.
- Codex CLI menggunakan Laravel MCP tools.