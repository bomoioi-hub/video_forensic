# VIDEO FORENSICS AI

A web-based digital video forensics laboratory that runs locally on XAMPP. [Versi Bahasa Indonesia](README.md)

![Analysis workspace](documentation/images/analysis.jpg)

The application takes in video evidence, computes and verifies SHA-256 hashes, examines metadata, frames, compression, noise and audio, keeps a chain of custody, and produces a PDF report that a second person reviews and anyone can verify through its QR code. All analysis runs on your own machine, with no paid API and no internet connection. The interface and reports are in Indonesian.

## Limits you need to know

No algorithm can guarantee the authenticity of a video under all conditions. An anomaly is not proof of deliberate manipulation, and the absence of anomalies is not proof of authenticity. Detection thresholds were tested on synthetic videos whose edits are known exactly. They have not been validated on a large forensic dataset, so this project makes no accuracy claim. Read the [methodology](documentation/METHODOLOGY.md) (Indonesian) before relying on results in a case.

No deepfake detection model is bundled. Until an administrator installs an ONNX model, the application shows `MODEL NOT CONFIGURED` and makes no statement about deepfakes.

## Features

| Area | What it does |
|---|---|
| Evidence | Resumable chunked upload, nine container families, private read-only originals, working copies, hash verification |
| Visual analysis | Frozen and repeated frames, insertion, deletion, splicing, compression and GOP, noise, optical flow, colour and lighting, ELA as a visual aid, scene detection |
| Audio analysis | Waveform, spectrogram, silence, discontinuities, background noise shifts, stream synchronisation |
| Reporting | Nine-chapter PDF with appendices, frozen versions, review and approval, QR code and final PDF hash |
| Governance | Four roles with an editable permission matrix, append-only HMAC-chained custody and audit logs, backup and restore |
| Assistant | Rule-based by default; optional local LLM through Ollama, or an external API that must be enabled deliberately |

## Quick start (Windows 10/11)

Install XAMPP 8.2, Composer, 64-bit Python 3.11 to 3.13, and FFmpeg 5.1 or newer. Place the project outside `htdocs`, for example with `git clone https://github.com/bomoioi-hub/video_forensic.git C:\video-forensics-ai`, start MySQL from the XAMPP Control Panel, and run `install.bat`. When it finishes, restart Apache and run `start.bat`. The default address is `http://localhost:8088`.

On Linux, `php scripts/setup.php check` and the same `setup.php` commands used by the batch files work as well; see [TESTING.md](documentation/TESTING.md).

## Licence

Project code is released under the [MIT licence](LICENSE). Dependencies and AI models keep their own licences; see [THIRD_PARTY.md](documentation/THIRD_PARTY.md).
